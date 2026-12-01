{{-- $users, $total, $segment --}}
@include('engagement::partials.styles')

<div class="eng">
    <p class="eng-muted">
        {{ number_format($total) }} users, as of {{ $segment->refreshed_at?->format('j M Y H:i') ?? 'never' }}.
        @if ($total > count($users))
            The first {{ number_format(count($users)) }} are shown.
        @endif
    </p>

    @if ($users === [])
        <p class="eng-empty">Nobody matches.</p>
    @else
        <div class="eng-scroll">
            <table class="eng-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Units</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td><span class="eng-name">{{ $user['name'] ?? '—' }}</span> <span class="eng-muted">ID {{ $user['id'] }}</span></td>
                            <td>
                                {{ collect($user['units'])->map(fn (array $unit) => ($unit['community'] ?? '') . ' ' . ($unit['address'] ?? $unit['unit_number'] ?? ''))->implode(', ') ?: '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
