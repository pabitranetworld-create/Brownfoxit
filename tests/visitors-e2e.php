<?php
/**
 * Visitor statistics: real browsers are counted (sessions, page views, sources, new vs returning),
 * bots are not, the time-on-page beacon works, and the admin report + live panel load.
 *
 *   php tests/visitors-e2e.php http://127.0.0.1:8000 admin@example.com 'Secret@12345'
 */

[$script, $base, $email, $password] = $argv + [null, 'http://127.0.0.1:8000', 'admin@example.com', 'Secret@12345'];
require __DIR__.'/lib.php';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$chrome = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Mobile Safari/537.36';
$before = DB::table('visitor_sessions')->count();

echo "== Visitors: a real browser is counted\n";
$jar = tempnam(sys_get_temp_dir(), 'jar');
$r = http('GET', '/?utm_source=newsletter&utm_campaign=dec', null, ["User-Agent: {$chrome}", 'Referer: https://www.google.com/']);
ok($r['code'] === 200 && preg_match('/var t="([A-Za-z0-9]{16})"/', $r['body'], $m) === 1, 'page carries the time-on-page beacon');
$s = DB::table('visitor_sessions')->orderByDesc('id')->first();
ok(DB::table('visitor_sessions')->count() === $before + 1 && $s->source === 'search' && $s->search_engine === 'Google' && $s->device === 'mobile' && $s->browser === 'Chrome' && $s->os === 'Android' && $s->is_new, 'session: Google search, mobile Chrome on Android, new visitor');
ok($s->ip_anon === null || ! preg_match('/\.\d{1,3}\.\d{1,3}\.[1-9]\d*$/', (string) $s->ip_anon) , 'IP address is stored anonymised');
http('GET', '/about', null, ["User-Agent: {$chrome}"]);
$s2 = DB::table('visitor_sessions')->where('id', $s->id)->first();
ok(DB::table('visitor_sessions')->count() === $before + 1 && (int) $s2->pageviews === 2, 'second page in the same visit is added to that visit');
$pv = DB::table('visitor_pageviews')->where('session_id', $s->id)->orderBy('id')->first();
ok($pv && $pv->path === '/' && filled($pv->title), 'page view stores path and title');
DB::table('visitor_pageviews')->where('id', $pv->id)->update(['created_at' => now()->subSeconds(40)]);
$pr = http('POST', '/_v', http_build_query(['t' => $pv->token, 'e' => 'ping']), ["User-Agent: {$chrome}", 'Content-Type: application/x-www-form-urlencoded']);
ok($pr['code'] === 204 && (int) DB::table('visitor_pageviews')->where('id', $pv->id)->value('seconds') >= 39, 'beacon records time on page');

echo "== Visitors: returning visitor, bots and direct traffic\n";
DB::table('visitor_sessions')->where('id', $s->id)->update(['last_seen_at' => now()->subHour()]);
http('GET', '/services', null, ["User-Agent: {$chrome}"]);
$s3 = DB::table('visitor_sessions')->orderByDesc('id')->first();
ok($s3->id !== $s->id && ! $s3->is_new && $s3->visitor_id === $s->visitor_id && $s3->source === 'direct', 'new visit after 30 min idle, same visitor marked returning');
$n = DB::table('visitor_sessions')->count();
$jar = tempnam(sys_get_temp_dir(), 'jar');
http('GET', '/', null, ['User-Agent: Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)']);
http('GET', '/');
ok(DB::table('visitor_sessions')->count() === $n, 'bots and requests without a browser are not counted');
http('GET', '/blog', null, ["User-Agent: {$chrome}", 'Referer: https://m.facebook.com/']);
ok(DB::table('visitor_sessions')->orderByDesc('id')->value('source') === 'social', 'Facebook visit is social traffic');

echo "== Visitors: admin report\n";
$jar = tempnam(sys_get_temp_dir(), 'jar');
$f = form(get('/admin/login')['body'], '/admin/login');
set($f['fields'], 'email', $email);
set($f['fields'], 'password', $password);
submit($f['action'], $f['fields']);
$nAdmin = DB::table('visitor_sessions')->count();
http('GET', '/', null, ["User-Agent: {$chrome}"]);
ok(DB::table('visitor_sessions')->count() === $nAdmin, 'admin\'s own visits are not counted');
foreach (array_keys(App\Analytics\Report::RANGES) as $range) {
    $page = get('/admin/visitors?range='.$range);
    ok($page['code'] === 200 && str_contains($page['body'], 'এখন যারা সাইটে আছেন') && str_contains($page['body'], 'সবচেয়ে বেশি দেখা পেইজ'), "report loads: {$range}");
}
$page = get('/admin/visitors?range=today');
ok(str_contains($page['body'], 'Google') && str_contains($page['body'], 'Android'), 'report lists search engine and OS');
$live = json_decode(get('/admin/visitors/live')['body'], true);
ok(is_array($live['online'] ?? null) && count($live['online']) >= 1 && isset($live['cmp']['today']), 'live panel returns visitors online now');
ok(str_contains(get('/admin')['body'], 'জন এখন সাইটে'), 'dashboard shows the live visitor count');

echo "== Visitors: parsing\n";
ok(App\Analytics\UserAgent::parse('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1') === ['browser' => 'Safari', 'os' => 'iOS', 'device' => 'mobile'], 'iPhone Safari');
ok(App\Analytics\UserAgent::parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36 Edg/126.0')['browser'] === 'Edge', 'Edge on Windows');
ok(App\Analytics\Source::classify('https://www.bing.com/search?q=x', 'brownfoxit.com', [])['engine'] === 'Bing', 'Bing is a search engine');
ok(App\Analytics\Source::classify('https://brownfoxit.com/about', 'www.brownfoxit.com', [])['source'] === 'direct', 'own site is not a referrer');
ok(App\Analytics\Source::classify(null, 'brownfoxit.com', ['fbclid' => 'x'])['source'] === 'social', 'fbclid without referrer is Facebook');
if (App\Analytics\GeoIp::installed()) {
    ok(App\Analytics\GeoIp::country('8.8.8.8') === 'US', 'country lookup works (8.8.8.8 = US)');
}

DB::table('visitor_sessions')->where('id', '>', $before)->delete();
echo $failures ? "VISITORS TEST FAILED ({$failures})\n" : "VISITORS TEST PASSED\n";
exit($failures ? 1 : 0);
