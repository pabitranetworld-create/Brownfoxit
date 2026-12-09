@extends('admin.layout')

@section('title', 'ভিজিটর পরিসংখ্যান')

@php
    $devIcon = ['desktop' => 'fa-solid fa-desktop', 'mobile' => 'fa-solid fa-mobile-screen', 'tablet' => 'fa-solid fa-tablet-screen-button'];
    $srcName = ['direct' => 'Direct (সরাসরি)', 'search' => 'Search engine', 'social' => 'Social media', 'referral' => 'অন্য ওয়েবসাইট', 'campaign' => 'Campaign / Ads'];
    $srcIcon = ['direct' => 'fa-solid fa-arrow-pointer', 'search' => 'fa-solid fa-magnifying-glass', 'social' => 'fa-solid fa-share-nodes', 'referral' => 'fa-solid fa-link', 'campaign' => 'fa-solid fa-bullhorn'];
    $diff = fn ($a, $b) => $b > 0 ? round(($a - $b) * 100 / $b) : null;
    $tMax = max(1, max(array_map(fn ($x) => max($x['views'], $x['visitors']), $trend ?: [['views' => 0, 'visitors' => 0]])));
    $hMax = max(1, max(array_column($hours, 'views')));
    $nowH = (int) now()->format('G');
    $peak = array_search(max(array_column($hours, 'views')), array_column($hours, 'views'));
@endphp

@section('content')
    <div class="vs-head">
        <div class="vs-ranges">
            @foreach (\App\Analytics\Report::RANGES as $k => $label)
                <a href="{{ route('admin.visitors.index', ['range' => $k]) }}" @class(['on' => $r->range === $k])>{{ $label }}</a>
            @endforeach
        </div>
        <a href="{{ route('admin.settings.edit', 'visitors') }}" class="adm-btn ghost sm"><i class="fa-solid fa-gear"></i> ট্র্যাকিং সেটিংস</a>
    </div>

    {{-- live + today --}}
    <div class="vs-top">
        <div class="adm-card vs-live">
            <div class="vs-live-n"><span class="vs-dot"></span><strong data-live-count>{{ count($online) }}</strong><span>এখন সাইটে আছেন<br><small>(গত ৫ মিনিট)</small></span></div>
            <div class="vs-today">
                <div><small>আজ ভিজিটর</small><strong data-today>{{ number_format($cmp['today']) }}</strong>
                    @php($d = $diff($cmp['today'], $cmp['yesterday_same']))
                    <em data-today-diff class="{{ $d === null ? '' : ($d >= 0 ? 'up' : 'down') }}">@if ($d !== null){{ $d >= 0 ? '▲' : '▼' }} {{ abs($d) }}% গতকালের এই সময়ের তুলনায়@endif</em></div>
                <div><small>আজ পেইজ ভিউ</small><strong data-views>{{ number_format($cmp['views_today']) }}</strong></div>
                <div><small>গতকাল মোট ভিজিটর</small><strong>{{ number_format($cmp['yesterday_total']) }}</strong></div>
            </div>
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-h"><h3><i class="fa-solid fa-signal"></i> এখন যারা সাইটে আছেন</h3><span class="adm-muted vs-small">প্রতি ১৫ সেকেন্ডে নিজে থেকে আপডেট হয়</span></div>
        <div class="vs-table-wrap">
            <table class="vs-table" data-live-table>
                <thead><tr><th>দেশ</th><th>এখন যে পেইজে</th><th>কোথা থেকে এসেছে</th><th>ডিভাইস</th><th>পেইজ</th><th>সময়</th></tr></thead>
                <tbody>
                    @forelse ($online as $o)
                        <tr><td>{{ $o['flag'] }} {{ $o['country'] }}</td><td><span class="vs-path" title="{{ $o['title'] }}">{{ $o['page'] }}</span></td><td>{{ $o['source'] }}</td><td><i class="{{ $devIcon[$o['device']] ?? 'fa-solid fa-desktop' }}"></i> {{ $o['browser'] }} · {{ $o['os'] }}</td><td>{{ $o['pages'] }}</td><td>{{ $o['duration'] }}</td></tr>
                    @empty
                        <tr class="vs-none"><td colspan="6">এই মুহূর্তে কেউ নেই।</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- summary for the range --}}
    <div class="vs-kpis">
        <div><i class="fa-solid fa-users"></i><strong>{{ number_format($summary['visitors']) }}</strong><span>ভিজিটর (ইউনিক)</span></div>
        <div><i class="fa-solid fa-door-open"></i><strong>{{ number_format($summary['sessions']) }}</strong><span>ভিজিট</span></div>
        <div><i class="fa-solid fa-eye"></i><strong>{{ number_format($summary['pageviews']) }}</strong><span>পেইজ ভিউ</span></div>
        <div><i class="fa-solid fa-layer-group"></i><strong>{{ $summary['pages_per_visit'] }}</strong><span>পেইজ / ভিজিট</span></div>
        <div><i class="fa-regular fa-clock"></i><strong>{{ \App\Analytics\Report::dur($summary['avg_duration']) }}</strong><span>গড় সময়</span></div>
        <div><i class="fa-solid fa-person-walking-arrow-right"></i><strong>{{ $summary['bounce'] }}%</strong><span>Bounce (১ পেইজ দেখে চলে গেছে)</span></div>
        <div><i class="fa-solid fa-user-plus"></i><strong>{{ $summary['new_pct'] }}%</strong><span>নতুন · {{ 100 - $summary['new_pct'] }}% ফিরে এসেছেন</span></div>
    </div>

    <div class="adm-card">
        <div class="adm-card-h"><h3><i class="fa-solid fa-chart-column"></i> ট্রাফিক — {{ \App\Analytics\Report::RANGES[$r->range] }}</h3><span class="vs-legend"><i class="a"></i> ভিজিটর <i class="b"></i> পেইজ ভিউ</span></div>
        <div class="vs-chart" style="--n: {{ count($trend) }}">
            @foreach ($trend as $i => $p)
                <div class="vs-col" title="{{ $p['label'] }} — {{ $p['visitors'] }} ভিজিটর, {{ $p['views'] }} পেইজ ভিউ">
                    <span class="b" style="height: {{ round($p['views'] * 100 / $tMax, 1) }}%"></span>
                    <span class="a" style="height: {{ round($p['visitors'] * 100 / $tMax, 1) }}%"></span>
                    @if (count($trend) <= 14 || $i % max(1, intdiv(count($trend), 10)) === 0)<em>{{ $p['label'] }}</em>@endif
                </div>
            @endforeach
        </div>
    </div>

    <div class="vs-grid">
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-regular fa-clock"></i> কোন সময়ে বেশি ভিজিট (২৪ ঘণ্টা)</h3><span class="adm-muted vs-small">ব্যস্ততম: {{ $hours[$peak]['label'] ?? '' }}</span></div>
            <div class="vs-hours">
                @foreach ($hours as $h => $p)
                    <div @class(['vs-h', 'now' => $h === $nowH && in_array($r->range, ['today', '7d', '30d', '12m', 'all']), 'peak' => $h === $peak && $p['views'] > 0]) title="{{ $p['label'] }} — {{ $p['views'] }} পেইজ ভিউ">
                        <span style="height: {{ round($p['views'] * 100 / $hMax, 1) }}%"></span>@if ($h % 3 === 0)<em>{{ $h }}</em>@endif
                    </div>
                @endforeach
            </div>
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-route"></i> ট্রাফিক কোথা থেকে আসছে</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $srcName[$x['key']] ?? $x['key'], 'n' => $x['n'], 'pct' => $x['pct'], 'icon' => '<i class="'.($srcIcon[$x['key']] ?? 'fa-solid fa-link').'"></i>'], $sources)])
        </div>
    </div>

    <div class="vs-grid three">
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-earth-asia"></i> দেশ</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['name'], 'n' => $x['n'], 'pct' => $x['pct'], 'icon' => e($x['flag'])], $countries)])
            @unless ($geoip)
                <div class="vs-note"><i class="fa-solid fa-circle-info"></i> দেশ চেনার ডেটাবেস এখনো নামানো হয়নি।
                    <form method="post" action="{{ route('admin.visitors.geoip') }}">@csrf<button class="adm-btn sm" type="submit"><i class="fa-solid fa-download"></i> এখন নামান</button></form></div>
            @endunless
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-magnifying-glass"></i> সার্চ ইঞ্জিন</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['key'], 'n' => $x['n'], 'pct' => $x['pct']], $engines)])
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-link"></i> অন্য সাইট ও সোশ্যাল</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['key'], 'n' => $x['n'], 'icon' => '<i class="'.($srcIcon[$x['source']] ?? 'fa-solid fa-link').'"></i>'], $referrers)])
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-brands fa-chrome"></i> ব্রাউজার</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['key'] ?: 'Other', 'n' => $x['n'], 'pct' => $x['pct']], $browsers)])
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-microchip"></i> অপারেটিং সিস্টেম</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['key'] ?: 'Other', 'n' => $x['n'], 'pct' => $x['pct']], $os)])
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-mobile-screen"></i> ডিভাইস</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => ucfirst($x['key'] ?: 'Other'), 'n' => $x['n'], 'pct' => $x['pct'], 'icon' => '<i class="'.($devIcon[$x['key']] ?? 'fa-solid fa-desktop').'"></i>'], $devices)])
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-h"><h3><i class="fa-solid fa-file-lines"></i> সবচেয়ে বেশি দেখা পেইজ</h3></div>
        @if (empty($pages))<p class="adm-muted vs-empty">এখনো কোনো ডেটা নেই।</p>@else
        <div class="vs-table-wrap"><table class="vs-table">
            <thead><tr><th>পেইজ</th><th>ভিউ</th><th>ভিজিটর</th><th>গড় সময়</th></tr></thead>
            <tbody>@foreach ($pages as $p)<tr><td><a href="{{ url($p['path']) }}" target="_blank" class="vs-path"><strong>{{ \Illuminate\Support\Str::limit($p['title'] ?: $p['path'], 70) }}</strong><small>{{ $p['path'] }}</small></a></td><td>{{ number_format($p['views']) }}</td><td>{{ number_format($p['visitors']) }}</td><td>{{ $p['time'] }}</td></tr>@endforeach</tbody>
        </table></div>
        @endif
    </div>

    <div class="vs-grid">
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-brands fa-google"></i> সার্চ থেকে কোন পেইজে ঢুকেছে</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['key'], 'n' => $x['n']], $landings)])
            <p class="adm-muted vs-small vs-foot">কোন শব্দ লিখে খুঁজেছে সেটা Google জানায় না — সেটা দেখতে Google Search Console ব্যবহার করুন।</p>
        </div>
        <div class="adm-card">
            <div class="adm-card-h"><h3><i class="fa-solid fa-keyboard"></i> সাইটের সার্চ বক্সে যা খুঁজেছে</h3></div>
            @include('admin.visitors._list', ['rows' => array_map(fn ($x) => ['label' => $x['key'], 'n' => $x['n']], $searches)])
        </div>
    </div>

    <div class="adm-card">
        <div class="adm-card-h"><h3><i class="fa-solid fa-clock-rotate-left"></i> সাম্প্রতিক ভিজিটর</h3></div>
        @if (empty($recent))<p class="adm-muted vs-empty">এখনো কোনো ডেটা নেই।</p>@else
        <div class="vs-table-wrap"><table class="vs-table">
            <thead><tr><th>কখন</th><th>দেশ / IP</th><th>কোথা থেকে</th><th>প্রথম পেইজ</th><th>ডিভাইস</th><th>পেইজ</th><th>সময়</th></tr></thead>
            <tbody>@foreach ($recent as $v)<tr>
                <td title="{{ $v['at'] }}">{{ $v['when'] }} @if ($v['new'])<span class="vs-tag">নতুন</span>@endif</td>
                <td>{{ $v['flag'] }} {{ $v['country'] }}<small class="vs-ip">{{ $v['ip'] }}</small></td>
                <td>{{ $v['source'] }}</td><td><span class="vs-path">{{ $v['landing'] }}</span></td>
                <td><i class="{{ $devIcon[$v['device']] ?? 'fa-solid fa-desktop' }}"></i> {{ $v['browser'] }} · {{ $v['os'] }}</td>
                <td>{{ $v['pages'] }}</td><td>{{ $v['duration'] }}</td></tr>@endforeach</tbody>
        </table></div>
        @endif
    </div>

    <p class="adm-muted vs-small vs-credit">শুধু সত্যিকারের ভিজিটর গোনা হয় — Google/Bing-এর bot, crawler আর Admin হিসেবে আপনার নিজের ভিজিট বাদ। পুরো IP রাখা হয় না।
        @if ($geoip) দেশের ডেটাবেস: {{ $geoip }} ·
            <form method="post" action="{{ route('admin.visitors.geoip') }}" class="vs-inline">@csrf<button type="submit" class="vs-linkbtn">আপডেট করুন</button></form> · @endif
        <a href="https://db-ip.com" target="_blank" rel="noopener">IP Geolocation by DB-IP</a></p>

    <script>
    (function () {
      var url = @json(route('admin.visitors.live')), dev = @json($devIcon);
      function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
      function tick() {
        if (document.visibilityState !== 'visible') return;
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
          document.querySelector('[data-live-count]').textContent = d.online.length;
          document.querySelector('[data-today]').textContent = d.cmp.today.toLocaleString();
          document.querySelector('[data-views]').textContent = d.cmp.views_today.toLocaleString();
          var tb = document.querySelector('[data-live-table] tbody');
          tb.innerHTML = d.online.length ? d.online.map(function (o) {
            return '<tr><td>' + esc(o.flag) + ' ' + esc(o.country) + '</td><td><span class="vs-path" title="' + esc(o.title) + '">' + esc(o.page) + '</span></td><td>' + esc(o.source) + '</td><td><i class="' + esc(dev[o.device] || 'fa-solid fa-desktop') + '"></i> ' + esc(o.browser) + ' · ' + esc(o.os) + '</td><td>' + o.pages + '</td><td>' + esc(o.duration) + '</td></tr>';
          }).join('') : '<tr class="vs-none"><td colspan="6">এই মুহূর্তে কেউ নেই।</td></tr>';
        }).catch(function () {});
      }
      setInterval(tick, 15000);
    })();
    </script>
@endsection
