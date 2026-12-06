@php
    use Uniparticle\FilamentEngagement\Reports\BusinessView as V;
    $kind = V::kind($data);
    $previous = $previous ?? null;
    $lowerIsBetter = $lowerIsBetter ?? [];
    $snapshots = $snapshots ?? [];
    $hints = $hints ?? [];
    $path = $path ?? '';
@endphp

@if ($kind === 'sections')
    @php
        $stats = array_filter($data, fn ($value) => ! is_array($value));
        $nested = array_filter($data, fn ($value) => is_array($value));
    @endphp

    @if ($stats !== [])
        @include('engagement::partials.business-node', ['data' => $stats, 'previous' => is_array($previous) ? array_intersect_key($previous, $stats) : null, 'lowerIsBetter' => $lowerIsBetter, 'snapshots' => $snapshots, 'hints' => $hints, 'path' => $path, 'title' => $title, 'depth' => $depth])
    @endif

    @foreach ($nested as $key => $value)
        @php
            $isNotes = $key === 'notes';
        @endphp
        <section class="{{ $isNotes ? '' : 'eng-card' }}" style="display:flex;flex-direction:column;gap:.75rem">
            @unless ($isNotes)
                @php
                    $tip = V::hint($hints, $path, $key);
                @endphp
                <h2 class="eng-card-title">{{ V::label($key) }}@if ($tip)<i class="eng-info" tabindex="0" data-tip="{{ $tip }}" aria-label="{{ $tip }}">i</i>@endif</h2>
            @endunless
            @include('engagement::partials.business-node', ['data' => $value, 'previous' => is_array($previous) && ! in_array((string) $key, $snapshots, true) ? ($previous[$key] ?? null) : null, 'lowerIsBetter' => $lowerIsBetter, 'snapshots' => $snapshots, 'hints' => $hints, 'path' => trim($path . '.' . $key, '.'), 'title' => $key, 'depth' => $depth + 1])
        </section>
    @endforeach

@elseif ($kind === 'stats')
    <div class="eng-stats">
        @foreach ($data as $key => $value)
            @php
                $change = is_array($previous) ? V::change($value, $previous[$key] ?? null) : null;
                $hasPrevious = is_array($previous) && array_key_exists($key, $previous) && ! in_array((string) $key, $snapshots, true);
            @endphp
            <div class="eng-card">
                @php
                    $tip = V::hint($hints, $path, $key);
                @endphp
                <div class="eng-stat-label">{{ V::label($key) }}@if ($tip)<i class="eng-info" tabindex="0" data-tip="{{ $tip }}" aria-label="{{ $tip }}">i</i>@endif</div>
                <div class="eng-stat-value">{{ V::format($key, $value) }}</div>
                @if ($hasPrevious)
                    @if ($change === null)
                        <div class="eng-delta">{{ is_numeric($value) && is_numeric($previous[$key] ?? null) && (float) $value == (float) $previous[$key] ? '■ No change' : 'No earlier data' }}</div>
                    @elseif ($change == 0)
                        <div class="eng-delta">■ No change</div>
                    @else
                        <div class="eng-delta {{ V::tone($key, $change, $lowerIsBetter) }}" data-tip="Change against the period of the same length just before the one shown. Compared dates are written at the top of the page.">
                            {{ $change > 0 ? '▲' : ($change < 0 ? '▼' : '■') }}
                            {{ number_format(abs($change), 1) }}% vs previous period
                        </div>
                    @endif
                @endif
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
    @include('engagement::partials.business-chart', ['rows' => $data, 'earlier' => is_array($previous) && V::kind($previous) === 'timeline' ? $previous : [], 'hints' => $hints, 'path' => $path])

@elseif ($kind === 'table')
    @include('engagement::partials.business-table', ['rows' => $data, 'hints' => $hints, 'path' => $path])

@else
    <div class="eng-empty">No data for this period.</div>
@endif
