<?php

namespace App\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** All numbers for Admin → ভিজিটর পরিসংখ্যান. Times are in the app timezone (Asia/Dhaka). */
class Report
{
    public const RANGES = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', '12m' => 'Last 12 months', 'all' => 'All time'];

    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public function __construct(public string $range = '30d')
    {
        $now = CarbonImmutable::now();
        [$this->from, $this->to] = match ($range) {
            'today' => [$now->startOfDay(), $now],
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now],
            '12m' => [$now->subMonths(11)->startOfMonth(), $now],
            'all' => [CarbonImmutable::parse((string) (DB::table('visitor_sessions')->min('started_at') ?: $now))->startOfDay(), $now],
            default => [$now->subDays(29)->startOfDay(), $now],
        };
        if (! isset(self::RANGES[$range])) {
            $this->range = '30d';
        }
    }

    protected function sessions()
    {
        return DB::table('visitor_sessions')->whereBetween('started_at', [$this->from, $this->to]);
    }

    protected function views()
    {
        return DB::table('visitor_pageviews')->whereBetween('created_at', [$this->from, $this->to]);
    }

    public function summary(): array
    {
        $s = $this->sessions();
        $sessions = (clone $s)->count();
        $visitors = (clone $s)->distinct()->count('visitor_id');
        $new = (clone $s)->where('is_new', true)->distinct()->count('visitor_id');
        $bounces = (clone $s)->where('pageviews', '<=', 1)->count();

        return [
            'visitors' => $visitors,
            'sessions' => $sessions,
            'pageviews' => $this->views()->count(),
            'avg_duration' => $sessions ? (int) round((clone $s)->avg('duration')) : 0,
            'bounce' => $sessions ? round($bounces * 100 / $sessions) : 0,
            'new_pct' => $visitors ? round(min($new, $visitors) * 100 / $visitors) : 0,
            'pages_per_visit' => $sessions ? round($this->views()->count() / $sessions, 1) : 0,
        ];
    }

    /** Today so far vs yesterday up to the same time of day. */
    public static function todayVsYesterday(): array
    {
        $now = now();
        $count = fn ($a, $b) => DB::table('visitor_sessions')->whereBetween('started_at', [$a, $b])->distinct()->count('visitor_id');
        $views = fn ($a, $b) => DB::table('visitor_pageviews')->whereBetween('created_at', [$a, $b])->count();
        $y = $now->copy()->subDay();

        return [
            'today' => $count($now->copy()->startOfDay(), $now), 'yesterday_same' => $count($y->copy()->startOfDay(), $y),
            'yesterday_total' => $count($y->copy()->startOfDay(), $y->copy()->endOfDay()),
            'views_today' => $views($now->copy()->startOfDay(), $now), 'views_yesterday_same' => $views($y->copy()->startOfDay(), $y),
        ];
    }

    public static function online(int $minutes = 5): array
    {
        $rows = DB::table('visitor_sessions')->where('last_seen_at', '>=', now()->subMinutes($minutes))->orderByDesc('last_seen_at')->limit(50)->get();
        $last = $rows->isEmpty() ? collect() : DB::table('visitor_pageviews')->whereIn('session_id', $rows->pluck('id'))->orderByDesc('id')->get(['session_id', 'path', 'title'])->unique('session_id')->keyBy('session_id');

        return $rows->map(fn ($r) => [
            'flag' => GeoIp::flag($r->country), 'country' => GeoIp::name($r->country), 'device' => $r->device, 'browser' => $r->browser, 'os' => $r->os,
            'source' => self::sourceLabel($r), 'page' => $last[$r->id]->path ?? $r->landing_path, 'title' => $last[$r->id]->title ?? null,
            'pages' => (int) $r->pageviews, 'since' => self::ago($r->started_at), 'duration' => self::dur((int) $r->duration), 'new' => (bool) $r->is_new,
        ])->all();
    }

    /** Visitors and page views per day (≤ 92 days) or per month. */
    public function trend(): array
    {
        $days = $this->from->diffInDays($this->to);
        $byMonth = $days > 92;
        $len = $byMonth ? 7 : 10;
        $v = $this->sessions()->selectRaw("substr(started_at, 1, {$len}) as k, count(distinct visitor_id) as n")->groupBy('k')->pluck('n', 'k');
        $p = $this->views()->selectRaw("substr(created_at, 1, {$len}) as k, count(*) as n")->groupBy('k')->pluck('n', 'k');
        $out = [];
        if ($this->range === 'today' || $this->range === 'yesterday') {
            return $this->hours();
        }
        for ($d = $this->from; $d <= $this->to; $d = $byMonth ? $d->addMonth() : $d->addDay()) {
            $k = $d->format($byMonth ? 'Y-m' : 'Y-m-d');
            $out[] = ['label' => $d->format($byMonth ? 'M Y' : 'd M'), 'visitors' => (int) ($v[$k] ?? 0), 'views' => (int) ($p[$k] ?? 0)];
        }

        return $out;
    }

    /** Page views by hour of day (0–23). */
    public function hours(): array
    {
        $rows = $this->views()->selectRaw('substr(created_at, 12, 2) as h, count(*) as n')->groupBy('h')->pluck('n', 'h');
        $v = $this->sessions()->selectRaw('substr(started_at, 12, 2) as h, count(distinct visitor_id) as n')->groupBy('h')->pluck('n', 'h');
        $out = [];
        for ($h = 0; $h < 24; $h++) {
            $k = str_pad((string) $h, 2, '0', STR_PAD_LEFT);
            $out[] = ['label' => $k.':00', 'visitors' => (int) ($v[$k] ?? 0), 'views' => (int) ($rows[$k] ?? 0)];
        }

        return $out;
    }

    public function breakdown(string $column, int $limit = 10): array
    {
        $rows = $this->sessions()->selectRaw("{$column} as k, count(distinct visitor_id) as n")->groupBy('k')->orderByDesc('n')->limit($limit)->get();
        $total = max(1, $rows->sum('n'));

        return $rows->map(fn ($r) => ['key' => $r->k, 'n' => (int) $r->n, 'pct' => round($r->n * 100 / $total)])->all();
    }

    public function countries(int $limit = 15): array
    {
        return array_map(fn ($r) => $r + ['name' => GeoIp::name($r['key']), 'flag' => GeoIp::flag($r['key'])], $this->breakdown('country', $limit));
    }

    public function referrers(int $limit = 10): array
    {
        $rows = $this->sessions()->whereNotNull('referrer_host')->whereIn('source', ['referral', 'social', 'campaign'])
            ->selectRaw('referrer_host as k, source, count(*) as n')->groupBy('k', 'source')->orderByDesc('n')->limit($limit)->get();

        return $rows->map(fn ($r) => ['key' => $r->k, 'source' => $r->source, 'n' => (int) $r->n])->all();
    }

    public function engines(): array
    {
        return array_values(array_filter($this->breakdown('search_engine', 10), fn ($r) => $r['key']));
    }

    public function topPages(int $limit = 15): array
    {
        $rows = $this->views()->join('visitor_sessions', 'visitor_sessions.id', '=', 'visitor_pageviews.session_id')
            ->selectRaw('visitor_pageviews.path as path, max(visitor_pageviews.title) as title, count(*) as views, count(distinct visitor_sessions.visitor_id) as visitors, avg(visitor_pageviews.seconds) as secs')
            ->groupBy('visitor_pageviews.path')->orderByDesc('views')->limit($limit)->get();

        return $rows->map(fn ($r) => ['path' => $r->path, 'title' => $r->title, 'views' => (int) $r->views, 'visitors' => (int) $r->visitors, 'time' => self::dur((int) round((float) $r->secs))])->all();
    }

    public function searchLandings(int $limit = 10): array
    {
        return $this->sessions()->where('source', 'search')->selectRaw('landing_path as k, count(*) as n')->groupBy('k')->orderByDesc('n')->limit($limit)->get()
            ->map(fn ($r) => ['key' => $r->k, 'n' => (int) $r->n])->all();
    }

    public function siteSearches(int $limit = 10): array
    {
        return $this->views()->whereNotNull('search_term')->selectRaw('lower(search_term) as k, count(*) as n')->groupBy('k')->orderByDesc('n')->limit($limit)->get()
            ->map(fn ($r) => ['key' => $r->k, 'n' => (int) $r->n])->all();
    }

    public static function recent(int $limit = 40): array
    {
        $rows = DB::table('visitor_sessions')->orderByDesc('started_at')->limit($limit)->get();

        return $rows->map(fn ($r) => [
            'flag' => GeoIp::flag($r->country), 'country' => GeoIp::name($r->country), 'ip' => $r->ip_anon, 'device' => $r->device, 'browser' => $r->browser, 'os' => $r->os,
            'source' => self::sourceLabel($r), 'landing' => $r->landing_path, 'pages' => (int) $r->pageviews, 'duration' => self::dur((int) $r->duration),
            'when' => self::ago($r->started_at), 'at' => (string) $r->started_at, 'new' => (bool) $r->is_new,
        ])->all();
    }

    public static function sourceLabel(object $r): string
    {
        return match ($r->source) {
            'search' => ($r->search_engine ?: 'Search'),
            'social' => ($r->referrer_host ?: 'Social'),
            'referral' => ($r->referrer_host ?: 'Referral'),
            'campaign' => 'Campaign: '.($r->campaign ?: $r->referrer_host),
            default => 'Direct',
        };
    }

    public static function dur(int $s): string
    {
        if ($s < 60) {
            return $s.'s';
        }
        if ($s < 3600) {
            return intdiv($s, 60).'m '.($s % 60).'s';
        }

        return intdiv($s, 3600).'h '.intdiv($s % 3600, 60).'m';
    }

    public static function ago(?string $t): string
    {
        return $t ? \Illuminate\Support\Carbon::parse($t)->diffForHumans(short: true) : '';
    }
}
