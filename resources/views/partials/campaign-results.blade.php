{{-- $campaign, $results, $platforms, $failures --}}
@include('engagement::partials.styles')

@php
    $rate = fn (?float $value) => $value === null ? '' : " ({$value}%)";
@endphp

<div class="eng">
    <p class="eng-muted">
        Campaign ID {{ $campaign->code }} · segment “{{ $campaign->segment_name }}” ·
        {{ number_format($campaign->eligible) }} of {{ number_format($campaign->selected) }} users targeted
        @foreach (array_filter($campaign->excluded ?? []) as $reason => $count)
            · {{ number_format($count) }} {{ str_replace('_', ' ', $reason) }}
        @endforeach
    </p>

    <div class="eng-stats">
        @foreach ([
            ['Users reached', number_format($results['sent']['users_reached']), 'accepted by Firebase · devices refused: ' . number_format($results['sent']['failed'])],
            ['Received', number_format($results['received']['users']), 'reported by the apps'],
            ['Opened', number_format($results['opened']['users']) . $rate($results['open_rate']), 'users who opened the push'],
            ['Clicked', number_format($results['clicked']['users']) . $rate($results['click_rate']), 'users who tapped it'],
            ['Read in the app', number_format($results['in_app']['read']), 'of ' . number_format($results['in_app']['listed']) . ' in the list'],
        ] as [$label, $value, $note])
            <div class="eng-card">
                <div class="eng-stat-label">{{ $label }}</div>
                <div class="eng-stat-value">{{ $value }}</div>
                <div class="eng-delta">{{ $note }}</div>
            </div>
        @endforeach
    </div>

    @if ($platforms !== [])
        <div class="eng-scroll">
            <table class="eng-table">
                <thead>
                    <tr>
                        <th>Platform</th>
                        <th class="num">Devices accepted</th>
                        <th class="num">Devices refused</th>
                        <th class="num">Users received</th>
                        <th class="num">Users opened</th>
                        <th class="num">Users clicked</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($platforms as $row)
                        <tr>
                            <td>{{ $row['platform'] ?? 'unknown' }}</td>
                            <td class="num">{{ number_format($row['sent']['accepted']) }}</td>
                            <td class="num">{{ number_format($row['sent']['failed']) }}</td>
                            <td class="num">{{ number_format($row['received']['users']) }}</td>
                            <td class="num">{{ number_format($row['opened']['users']) }}</td>
                            <td class="num">{{ number_format($row['clicked']['users']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="eng-empty">Not pushed yet.</p>
    @endif

    @if ($failures !== [])
        <p class="eng-muted">
            Refused because:
            {{ collect($failures)->map(fn (array $f) => ($f['error'] ?? 'unknown') . ' × ' . number_format($f['devices']))->implode(', ') }}
        </p>
    @endif
</div>
