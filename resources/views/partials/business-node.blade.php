@php
    use Uniparticle\FilamentEngagement\Reports\BusinessView as V;
    $kind = V::kind($data);
@endphp

@if ($kind === 'sections')
    @php
        $stats = array_filter($data, fn ($value) => ! is_array($value));
        $nested = array_filter($data, fn ($value) => is_array($value));
    @endphp

    @if ($stats !== [])
        @include('engagement::partials.business-node', ['data' => $stats, 'title' => $title, 'depth' => $depth])
    @endif

    @foreach ($nested as $key => $value)
        @php
            $isNotes = $key === 'notes';
        @endphp
        <section class="{{ $isNotes ? '' : 'eng-card' }}" style="display:flex;flex-direction:column;gap:.75rem">
            @unless ($isNotes)
                <span class="eng-card-title">{{ V::label($key) }}</span>
            @endunless
            @include('engagement::partials.business-node', ['data' => $value, 'title' => $key, 'depth' => $depth + 1])
        </section>
    @endforeach

@elseif ($kind === 'stats')
    <div class="eng-stats">
        @foreach ($data as $key => $value)
            <div class="eng-card">
                <div class="eng-stat-label">{{ V::label($key) }}</div>
                <div class="eng-stat-value">{{ V::format($key, $value) }}</div>
            </div>
        @endforeach
    </div>

@elseif ($kind === 'notes')
    <div class="eng-card eng-notice">
        @foreach ($data as $note)
            <p class="eng-muted" style="margin:0 0 .25rem">{{ $note }}</p>
        @endforeach
    </div>

@elseif ($kind === 'timeline')
    @php
        $series = V::series($data);
        $peak = $series ? max(1, ...array_map(fn ($row) => (float) $row[$series], $data)) : 1;
        $columns = V::series_all($data);
    @endphp

    @if ($series)
        <div>
            <span class="eng-muted">{{ V::label($series) }} over the selected period</span>
            <div style="display:flex;align-items:flex-end;gap:2px;height:120px;margin-top:.4rem;direction:ltr">
                @foreach ($data as $row)
                    <div title="{{ $row['period'] }}: {{ V::format($series, $row[$series]) }}"
                         style="flex:1;min-width:2px;background:var(--s1);border-radius:3px 3px 0 0;height:{{ max(2, round($row[$series] / $peak * 100)) }}%;opacity:{{ $row[$series] > 0 ? 1 : .25 }}"></div>
                @endforeach
            </div>
        </div>
    @endif

    <details>
        <summary class="eng-muted" style="cursor:pointer">Show the table</summary>
        <div class="eng-scroll">
            <table class="eng-table">
                <thead><tr><th>Period</th>@foreach ($columns as $column)<th class="num">{{ V::label($column) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($data as $row)
                        <tr><td>{{ $row['period'] }}</td>@foreach ($columns as $column)<td class="num">{{ V::format($column, $row[$column] ?? null) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>

@elseif ($kind === 'table')
    @php
        $columns = array_keys($data[0]);
    @endphp
    <div class="eng-scroll">
        <table class="eng-table">
            <thead><tr>@foreach ($columns as $column)<th>{{ V::label($column) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($data as $row)
                    <tr>
                        @foreach ($columns as $column)
                            <td class="{{ is_int($row[$column] ?? null) || is_float($row[$column] ?? null) ? 'num' : '' }}">{{ V::format($column, $row[$column] ?? null) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

@else
    <div class="eng-empty">No data for this period.</div>
@endif
