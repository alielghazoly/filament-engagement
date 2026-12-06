@php
    use Uniparticle\FilamentEngagement\Reports\BusinessView as V;
    $hints = $hints ?? [];
    $path = $path ?? '';
    $series = V::series_all($rows);
    $names = [];
    foreach ($series as $c) { $names[$c] = V::label($c); }
    $points = array_map(fn ($r) => array_merge(['label' => (string) $r['period']], array_intersect_key($r, array_flip($series))), $rows);
    $earlierPoints = array_map(fn ($r) => array_merge(['label' => (string) $r['period']], array_intersect_key($r, array_flip($series))), $earlier ?? []);
    $count = count($points);
    $ticks = collect([0, (int) round(($count - 1) / 4), (int) round(($count - 1) / 2), (int) round(($count - 1) * 3 / 4), $count - 1])->unique();
    $first = $series[0] ?? null;
@endphp

@if ($first)
<div wire:key="chart-{{ md5(json_encode([$points, $earlierPoints])) }}"
     x-data="{
        points: @js($points), earlier: @js($earlierPoints), names: @js($names), metric: @js($first), i: null,
        get max() {
            const values = this.points.map(p => p[this.metric] ?? 0).concat(this.earlier.map(p => p[this.metric] ?? 0));
            const peak = Math.max(1, ...values);
            const magnitude = 10 ** Math.max(0, Math.floor(Math.log10(peak)));
            return Math.max(4, Math.ceil(Math.ceil(peak / magnitude) * magnitude / 4) * 4);
        },
        x(i, n) { return n > 1 ? i / (n - 1) * 1000 : 500; },
        y(v) { return 240 - (v ?? 0) / this.max * 240; },
        line(list) { return list.map((p, i) => this.x(i, list.length) + ',' + this.y(p[this.metric])).join(' '); },
        area() { return this.x(0, this.points.length) + ',240 ' + this.line(this.points) + ' ' + this.x(this.points.length - 1, this.points.length) + ',240'; },
        fmt(v) { return v === null || v === undefined ? '—' : Number(v).toLocaleString(undefined, { maximumFractionDigits: 2 }); },
        pct(now, then) { return then ? ((now - then) / Math.abs(then) * 100) : null; },
     }">
    <div class="eng-card-head">
        <div class="eng-segment" role="group" aria-label="Figure to chart">
            @foreach ($names as $column => $label)
                <button type="button" x-on:click="metric = '{{ $column }}'; i = null" :aria-pressed="metric === '{{ $column }}'"
                        @if ($tip = V::hint($hints, $path, $column)) data-tip="{{ $tip }}" @endif>{{ $label }}</button>
            @endforeach
        </div>
        <div class="eng-legend">
            <span data-tip="The dates you picked at the top of the page."><span class="eng-key" style="background: var(--s1)"></span>This period</span>
            <template x-if="earlier.length"><span data-tip="The period of the same length just before, drawn as a dashed line so you can see growth or decline."><span class="eng-key" style="background: var(--ink-3)"></span>Previous period</span></template>
        </div>
    </div>

    <div class="eng-chart">
        <div class="eng-yaxis">
            <template x-for="step in [0, 1, 2, 3, 4]" :key="step">
                <span :style="`top: ${100 - step * 25}%`" x-text="fmt(max / 4 * step)"></span>
            </template>
        </div>

        <div class="eng-plot" tabindex="0" role="img" :aria-label="names[metric] + ' over the selected period. A data table follows.'"
             x-on:mousemove="const box = $el.getBoundingClientRect(); i = Math.max(0, Math.min(points.length - 1, Math.round(($event.clientX - box.left) / box.width * (points.length - 1))))"
             x-on:mouseleave="i = null" x-on:blur="i = null"
             x-on:keydown.right.prevent="i = Math.min(points.length - 1, (i ?? -1) + 1)"
             x-on:keydown.left.prevent="i = Math.max(0, (i ?? points.length) - 1)">
            <svg viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true">
                @for ($step = 0; $step <= 4; $step++)
                    <line x1="0" x2="1000" y1="{{ $step * 60 }}" y2="{{ $step * 60 }}" stroke="var(--grid)" stroke-width="1" vector-effect="non-scaling-stroke" />
                @endfor
                <polyline x-show="earlier.length" :points="line(earlier)" fill="none" stroke="var(--ink-3)" stroke-width="2" stroke-dasharray="6 5" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                <polygon :points="area()" fill="var(--s1)" fill-opacity="0.1" />
                <polyline :points="line(points)" fill="none" stroke="var(--s1)" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
            </svg>

            <template x-if="i !== null">
                <div>
                    <div class="eng-cross" :style="`left: ${i / Math.max(1, points.length - 1) * 100}%`"></div>
                    <div class="eng-tip" :style="i > points.length / 2 ? `right: calc(${100 - i / Math.max(1, points.length - 1) * 100}% + 10px)` : `left: calc(${i / Math.max(1, points.length - 1) * 100}% + 10px)`">
                        <div class="eng-muted" x-text="points[i].label"></div>
                        <div><span class="eng-key" style="background: var(--s1)"></span><b x-text="fmt(points[i][metric])"></b> <span x-text="names[metric].toLowerCase()"></span></div>
                        <template x-if="earlier[i]">
                            <div>
                                <span class="eng-key" style="background: var(--ink-3)"></span><b x-text="fmt(earlier[i][metric])"></b>
                                <span class="eng-muted" x-text="'on ' + earlier[i].label"></span>
                                <template x-if="pct(points[i][metric], earlier[i][metric]) !== null">
                                    <span class="eng-muted" x-text="(pct(points[i][metric], earlier[i][metric]) > 0 ? '▲ ' : '▼ ') + Math.abs(pct(points[i][metric], earlier[i][metric])).toFixed(1) + '%'"></span>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <div class="eng-xaxis">
            @foreach ($ticks as $index)
                <span style="left: {{ $count > 1 ? $index / ($count - 1) * 100 : 50 }}%; transform: translateX(-{{ $count > 1 ? $index / ($count - 1) * 100 : 50 }}%)">{{ $points[$index]['label'] }}</span>
            @endforeach
        </div>
    </div>

    <details class="eng-details">
        <summary>Show as table</summary>
        <div class="eng-scroll">
            <table class="eng-table">
                <thead><tr><th>Period</th>@foreach ($series as $c)<th class="num">{{ V::label($c) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr><td>{{ $row['period'] }}</td>@foreach ($series as $c)<td class="num">{{ V::format($c, $row[$c] ?? null) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
@endif
