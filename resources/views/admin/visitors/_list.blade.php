{{-- ranked list with bars: $rows = [['label'=>, 'n'=>, 'pct'=>, 'icon'=>?]] --}}
@if (empty($rows))
    <p class="adm-muted vs-empty">এখনো কোনো ডেটা নেই।</p>
@else
    <ul class="vs-list">
        @php($max = max(1, max(array_column($rows, 'n'))))
        @foreach ($rows as $row)
            <li>
                <span class="vs-bar" style="width: {{ round($row['n'] * 100 / $max) }}%"></span>
                <span class="vs-l">@if (! empty($row['icon']))<span class="vs-ico">{!! $row['icon'] !!}</span>@endif<span class="vs-t" title="{{ $row['label'] }}">{{ $row['label'] }}</span></span>
                <span class="vs-n">{{ number_format($row['n']) }}@isset($row['pct'])<small>{{ $row['pct'] }}%</small>@endisset</span>
            </li>
        @endforeach
    </ul>
@endif
