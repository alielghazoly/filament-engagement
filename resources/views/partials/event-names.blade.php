{{-- $rows: events by name; $bar: bool --}}
@if ($rows === [])
    <p class="eng-empty">No events in this period.</p>
@else
    @php($max = max(array_map(fn ($row) => (int) $row->events, $rows)) ?: 1)
    <div class="eng-scroll">
        <table class="eng-table">
            <thead><tr><th>Event</th><th class="num">Events</th><th class="num">Visitors</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td style="width: 55%">
                            @if ($row->section)<span class="eng-tag">{{ $row->section }}</span>@endif<span class="eng-name">{{ $row->name }}</span>
                            @if ($bar ?? false)
                                <div class="eng-bar" style="width: {{ round($row->events / $max * 100, 1) }}%"></div>
                            @endif
                        </td>
                        <td class="num">{{ number_format($row->events) }}</td>
                        <td class="num">{{ number_format($row->visitors) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
