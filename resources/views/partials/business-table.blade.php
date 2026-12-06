@php
    use Uniparticle\FilamentEngagement\Reports\BusinessView as V;
    $hints = $hints ?? [];
    $path = $path ?? '';
    $columns = array_keys($rows[0]);
    $numeric = array_values(array_filter($columns, fn ($c) => is_int($rows[0][$c] ?? null) || is_float($rows[0][$c] ?? null)));
    // the first number column gets a share bar, like the ranked lists on Usage Analytics
    $barColumn = collect($numeric)->first(fn ($c) => $c !== 'id' && ! str_ends_with($c, '_id'));
    $peak = $barColumn ? max(1, ...array_map(fn ($r) => (float) ($r[$barColumn] ?? 0), $rows)) : 1;
    $payload = array_map(function ($row) use ($columns) {
        $cells = [];
        foreach ($columns as $c) {
            $v = $row[$c] ?? null;
            $cells[] = ['t' => V::format($c, $v), 'v' => is_numeric($v) && ! is_string($v) ? (float) $v : (string) $v];
        }

        return $cells;
    }, $rows);
    $barIndex = $barColumn === null ? null : array_search($barColumn, $columns, true);
@endphp

<div class="eng-scroll" wire:key="table-{{ md5(json_encode($rows)) }}"
     x-data="{ rows: @js($payload), col: null, dir: 1, bar: @js($barIndex), peak: {{ $peak }},
               sort(i) { this.dir = this.col === i ? -this.dir : -1; this.col = i;
                         this.rows = [...this.rows].sort((a, b) => (a[i].v > b[i].v ? 1 : a[i].v < b[i].v ? -1 : 0) * this.dir); } }">
    <table class="eng-table">
        <thead>
            <tr>
                @foreach ($columns as $i => $column)
                    <th class="{{ in_array($column, $numeric, true) ? 'num' : '' }}" style="cursor:pointer" x-on:click="sort({{ $i }})"
                        data-tip="{{ trim((V::hint($hints, $path, $column) ?? '') . ' Click to sort.') }}"
                        :aria-sort="col === {{ $i }} ? (dir > 0 ? 'ascending' : 'descending') : 'none'">
                        {{ V::label($column) }}<span x-show="col === {{ $i }}" x-text="dir > 0 ? ' ▲' : ' ▼'"></span>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <template x-for="(row, r) in rows" :key="r">
                <tr>
                    @foreach ($columns as $i => $column)
                        <td class="{{ in_array($column, $numeric, true) ? 'num' : '' }}">
                            <span x-text="row[{{ $i }}].t"></span>
                            @if ($barIndex === $i)
                                <div class="eng-bar" :style="`width: ${Math.max(2, (row[{{ $i }}].v / peak) * 100)}%`"></div>
                            @endif
                        </td>
                    @endforeach
                </tr>
            </template>
        </tbody>
    </table>
</div>
