{{-- $rows: operations; $columns: key => heading; $bar: bool --}}
@if ($rows === [])
    <p class="eng-empty">{{ $empty ?? 'No data in this period.' }}</p>
@else
    @php($max = max(array_map(fn ($row) => (int) $row->calls, $rows)) ?: 1)
    <div class="eng-scroll">
        <table class="eng-table">
            <thead>
                <tr>
                    <th>Operation</th>
                    @foreach ($columns as $heading)
                        <th class="num">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td style="width: 55%">
                            <span class="eng-tag">{{ $row->type }}</span><span class="eng-name">{{ $row->name }}</span>
                            @if ($bar ?? false)
                                <div class="eng-bar" style="width: {{ round($row->calls / $max * 100, 1) }}%"></div>
                            @endif
                        </td>
                        @foreach (array_keys($columns) as $key)
                            <td class="num">{{ number_format((float) $row->{$key}) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
