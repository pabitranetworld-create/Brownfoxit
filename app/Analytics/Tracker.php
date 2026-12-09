<?php

namespace App\Analytics;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records one page view per real visitor request. Cookies: bfi_vid (anonymous visitor id, 13 months,
 * for new vs returning) and bfi_vs (visit, 30 min of inactivity). Bots, admins and prefetches are skipped.
 */
class Tracker
{
    public const SESSION_MINUTES = 30;

    public static function enabled(): bool
    {
        return (bool) setting('visitors.enabled', true);
    }

    public static function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson() || $response->getStatusCode() !== 200) {
            return false;
        }
        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return false;
        }
        if ($request->is('admin', 'admin/*', '_deploy*', 'payment/*', 'livewire/*') || $request->routeIs('robots', 'sitemap*')) {
            return false;
        }
        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?: $request->header('Purpose') ?: $request->header('X-Moz')));
        if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
            return false;
        }
        if (UserAgent::isBot($request->userAgent())) {
            return false;
        }
        if (setting('visitors.exclude_admins', true) && $request->user()?->isAdmin()) {
            return false;
        }

        return self::enabled();
    }

    /** Store the hit; returns the page-view token for the time-on-page beacon, or null. */
    public static function record(Request $request, Response $response): ?string
    {
        $now = now();
        $vid = (string) $request->cookie('bfi_vid');
        $isNew = ! preg_match('/^[a-f0-9]{32}$/', $vid);
        if ($isNew) {
            $vid = bin2hex(random_bytes(16));
        }
        $sToken = (string) $request->cookie('bfi_vs');
        $session = preg_match('/^[a-f0-9]{32}$/', $sToken)
            ? DB::table('visitor_sessions')->where('token', $sToken)->where('last_seen_at', '>=', $now->copy()->subMinutes(self::SESSION_MINUTES))->first()
            : null;

        $path = '/'.ltrim(mb_substr($request->getPathInfo(), 0, 250), '/');
        if (! $session) {
            $ua = UserAgent::parse($request->userAgent());
            $src = Source::classify($request->headers->get('referer'), $request->getHost(), $request->query());
            $ip = (string) $request->ip();
            $sToken = bin2hex(random_bytes(16));
            $sid = DB::table('visitor_sessions')->insertGetId([
                'token' => $sToken, 'visitor_id' => $vid,
                'is_new' => $isNew || ! DB::table('visitor_sessions')->where('visitor_id', $vid)->exists(),
                'ip_anon' => self::anonymize($ip), 'country' => self::country($request, $ip),
                'browser' => $ua['browser'], 'os' => $ua['os'], 'device' => $ua['device'],
                'source' => $src['source'], 'referrer_host' => $src['host'], 'search_engine' => $src['engine'], 'campaign' => $src['campaign'],
                'landing_path' => $path, 'pageviews' => 1, 'duration' => 0, 'started_at' => $now, 'last_seen_at' => $now,
            ]);
        } else {
            $sid = $session->id;
            DB::table('visitor_sessions')->where('id', $sid)->update([
                'pageviews' => DB::raw('pageviews + 1'), 'last_seen_at' => $now,
                'duration' => max(0, $now->getTimestamp() - strtotime((string) $session->started_at)),
            ]);
        }

        $term = null;
        if ($request->filled('q') && $request->is('shop', 'shop/*', 'blog', 'blog/*')) {
            $term = mb_substr(trim((string) $request->query('q')), 0, 120);
        }
        $pvToken = Str::random(16);
        DB::table('visitor_pageviews')->insert([
            'session_id' => $sid, 'token' => $pvToken, 'path' => $path,
            'title' => self::title((string) $response->getContent()), 'search_term' => $term, 'seconds' => 0, 'created_at' => $now,
        ]);

        $secure = $request->isSecure();
        $response->headers->setCookie(cookie('bfi_vid', $vid, 60 * 24 * 395, '/', null, $secure, true, false, 'Lax'));
        $response->headers->setCookie(cookie('bfi_vs', $sToken, self::SESSION_MINUTES, '/', null, $secure, true, false, 'Lax'));

        if (random_int(1, 400) === 1) {
            self::prune();
        }

        return $pvToken;
    }

    /** Beacon from the page: keeps "online now" and time-on-page up to date. */
    public static function ping(string $token): void
    {
        $pv = DB::table('visitor_pageviews')->where('token', $token)->where('created_at', '>=', now()->subHours(6))->first();
        if (! $pv) {
            return;
        }
        $now = now();
        DB::table('visitor_pageviews')->where('id', $pv->id)->update(['seconds' => min(3600, max(0, $now->getTimestamp() - strtotime((string) $pv->created_at)))]);
        $s = DB::table('visitor_sessions')->where('id', $pv->session_id)->first(['started_at']);
        if ($s) {
            DB::table('visitor_sessions')->where('id', $pv->session_id)->update(['last_seen_at' => $now, 'duration' => min(6 * 3600, max(0, $now->getTimestamp() - strtotime((string) $s->started_at)))]);
        }
    }

    public static function beaconScript(string $token): string
    {
        $url = json_encode(url('/_v'));

        return '<script>(function(){var t='.json_encode($token).',u='.$url.';function p(e){try{var d=new FormData();d.append("t",t);d.append("e",e);if(navigator.sendBeacon){navigator.sendBeacon(u,d)}else{fetch(u,{method:"POST",body:d,keepalive:true})}}catch(x){}}'
            .'setTimeout(function(){p("ping")},5000);setInterval(function(){if(document.visibilityState==="visible")p("ping")},20000);addEventListener("pagehide",function(){p("end")});})();</script>';
    }

    public static function prune(): void
    {
        $months = max(1, (int) setting('visitors.retention_months', 12));
        DB::table('visitor_sessions')->where('started_at', '<', now()->subMonths($months))->delete();
    }

    protected static function anonymize(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', (string) inet_ntop((string) inet_pton($ip)));

            return implode(':', array_slice($parts, 0, 3)).'::';
        }

        return null;
    }

    protected static function country(Request $request, string $ip): ?string
    {
        $cf = strtoupper((string) $request->header('CF-IPCountry'));
        if (preg_match('/^[A-Z]{2}$/', $cf) && $cf !== 'XX' && $cf !== 'T1') {
            return $cf;
        }

        return rescue(fn () => GeoIp::country($ip), null, false);
    }

    protected static function title(string $html): ?string
    {
        if (preg_match('~<title[^>]*>(.*?)</title>~is', substr($html, 0, 20000), $m)) {
            $t = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $t === '' ? null : mb_substr($t, 0, 255);
        }

        return null;
    }
}
