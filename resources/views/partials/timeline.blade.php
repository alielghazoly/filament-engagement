@php
    $unit = $unit ?? 'calls';
    $count = count($timeline);
    $peak = max(1, ...array_map(fn ($p) => max($p['users'], $p['guests']), $timeline));
    // round the axis up to a clean number divisible into four steps
    $magnitude = 10 ** max(0, (int) floor(log10($peak)));
    $top = (int) (ceil($peak / $magnitude) * $magnitude);
    $top = max(4, (int) (ceil($top / 4) * 4));
    $x = fn (int $i) => $count > 1 ? round($i / ($count - 1) * 1000, 2) : 500;
    $y = fn (int $v) => round(240 - $v / $top * 240, 2);
    $line = fn (string $key) => collect($timeline)->map(fn ($p, $i) => $x($i) . ',' . $y($p[$key]))->implode(' ');
    $labels = collect([0, (int) round(($count - 1) / 4), (int) round(($count - 1) / 2), (int) round(($count - 1) * 3 / 4), $count - 1])->unique();
@endphp

<div class="eng-chart" wire:key="timeline-{{ md5(json_encode($timeline)) }}"
     x-data="{ i: null, points: @js($timeline) }">
    <div class="eng-yaxis">
        @for ($step = 0; $step <= 4; $step++)
            <span style="top: {{ 100 - $step * 25 }}%">{{ number_format($top / 4 * $step) }}</span>
        @endfor
    </div>

    <div class="eng-plot" tabindex="0" role="img" aria-label="{{ ucfirst($unit) }} over time by signed-in users and guests. A data table follows."
         x-on:mousemove="const box = $el.getBoundingClientRect(); i = Math.max(0, Math.min(points.length - 1, Math.round(($event.clientX - box.left) / box.width * (points.length - 1))))"
         x-on:mouseleave="i = null" x-on:blur="i = null"
         x-on:keydown.right.prevent="i = Math.min(points.length - 1, (i ?? -1) + 1)"
         x-on:keydown.left.prevent="i = Math.max(0, (i ?? points.length) - 1)">
        <svg viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true">
            @for ($step = 0; $step <= 4; $step++)
                <line x1="0" x2="1000" y1="{{ $step * 60 }}" y2="{{ $step * 60 }}" stroke="var(--grid)" stroke-width="1" vector-effect="non-scaling-stroke" />
            @endfor
            @foreach (['guests' => '--s2', 'users' => '--s1'] as $key => $color)
                <polygon points="{{ $x(0) }},240 {{ $line($key) }} {{ $x($count - 1) }},240" fill="var({{ $color }})" fill-opacity="0.1" />
                <polyline points="{{ $line($key) }}" fill="none" stroke="var({{ $color }})" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
            @endforeach
        </svg>

        <template x-if="i !== null">
            <div>
                <div class="eng-cross" :style="`left: ${i / Math.max(1, points.length - 1) * 100}%`"></div>
                <div class="eng-tip" :style="i > points.length / 2 ? `right: calc(${100 - i / Math.max(1, points.length - 1) * 100}% + 10px)` : `left: calc(${i / Math.max(1, points.length - 1) * 100}% + 10px)`">
                    <div class="eng-muted" x-text="points[i].label"></div>
                    <div><span class="eng-key" style="background: var(--s1)"></span><b x-text="points[i].users.toLocaleString()"></b> signed-in</div>
                    <div><span class="eng-key" style="background: var(--s2)"></span><b x-text="points[i].guests.toLocaleString()"></b> guests</div>
                </div>
            </div>
        </template>
    </div>

    <div class="eng-xaxis">
        @foreach ($labels as $index)
            {{-- placed under its point; the shift keeps the first and last label inside the plot --}}
            <span style="left: {{ $x($index) / 10 }}%; transform: translateX(-{{ $x($index) / 10 }}%)">{{ $timeline[$index]['label'] }}</span>
        @endforeach
    </div>
</div>

<details class="eng-details">
    <summary>Show as table</summary>
    <div class="eng-scroll">
        <table class="eng-table">
            <thead><tr><th>Time</th><th class="num">Signed-in {{ $unit }}</th><th class="num">Guest {{ $unit }}</th></tr></thead>
            <tbody>
                @foreach ($timeline as $point)
                    <tr><td>{{ $point['label'] }}</td><td class="num">{{ number_format($point['users']) }}</td><td class="num">{{ number_format($point['guests']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
