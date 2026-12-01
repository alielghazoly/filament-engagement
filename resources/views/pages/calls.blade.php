<x-filament-panels::page>
    @include('engagement::partials.styles')

    <div class="eng">
        <div class="eng-toolbar">
            @foreach ([
                'period' => array_map(fn ($p) => $p[0], \Uniparticle\FilamentEngagement\Reports\UsageReport::PERIODS),
                'kind' => \Uniparticle\FilamentEngagement\Reports\UsageReport::KINDS,
                'audience' => \Uniparticle\FilamentEngagement\Reports\UsageReport::AUDIENCES,
            ] as $property => $options)
                <div class="eng-segment" role="group" aria-label="{{ ucfirst($property) }}">
                    @foreach ($options as $value => $label)
                        <button type="button" wire:click="$set('{{ $property }}', '{{ $value }}')"
                                aria-pressed="{{ $this->{$property} === $value ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endforeach
            <x-filament::button color="gray" size="sm" icon="heroicon-m-arrow-path" wire:click="$refresh">Refresh</x-filament::button>
            <x-filament::loading-indicator class="h-5 w-5" wire:loading />
        </div>

        <div class="eng" wire:loading.class="opacity-60">
            <section class="eng-stats">
                @foreach ([
                    'calls' => ['Total calls', 'up-good', ''],
                    'visitors' => ['Unique visitors', 'up-good', ''],
                    'users' => ['Signed-in users', 'up-good', ''],
                    'guests' => ['Anonymous visitors', '', ''],
                    'error_rate' => ['Error rate', 'up-bad', '%'],
                    'p95' => ['Response time (p95)', 'up-bad', ' ms'],
                ] as $key => [$label, $tone, $suffix])
                    @php($stat = $summary[$key])
                    <div class="eng-card">
                        <div class="eng-stat-label">{{ $label }}</div>
                        <div class="eng-stat-value">{{ $key === 'error_rate' ? $stat['value'] : number_format($stat['value']) }}{{ $suffix }}</div>
                        @if ($stat['change'] === null)
                            <div class="eng-delta">No earlier data</div>
                        @else
                            {{-- a fall in a "bad when rising" metric is good news --}}
                            @php($class = $stat['change'] == 0 || $tone === '' ? '' : (($stat['change'] > 0) === ($tone === 'up-good') ? 'up-good' : 'up-bad'))
                            <div class="eng-delta {{ $class }}">
                                {{ $stat['change'] > 0 ? '▲' : ($stat['change'] < 0 ? '▼' : '■') }}
                                {{ number_format(abs($stat['change']), 1) }}% vs previous period
                            </div>
                        @endif
                    </div>
                @endforeach
            </section>

            <section class="eng-card">
                <div class="eng-strip">
                    <div><span class="eng-stat-label">Active users, 24 hours</span><strong>{{ number_format($active['daily']) }}</strong></div>
                    <div><span class="eng-stat-label">Active users, 7 days</span><strong>{{ number_format($active['weekly']) }}</strong></div>
                    <div><span class="eng-stat-label">Active users, 30 days</span><strong>{{ number_format($active['monthly']) }}</strong></div>
                    <div title="Daily active users as a share of monthly active users"><span class="eng-stat-label">Stickiness (daily / monthly)</span><strong>{{ $active['stickiness'] }}%</strong></div>
                    <div><span class="eng-stat-label">Came back on 2+ days (selected period)</span><strong>{{ number_format($repeat) }}</strong></div>
                </div>
            </section>

            <section class="eng-card">
                <div class="eng-card-head">
                    <h2 class="eng-card-title">Traffic over time</h2>
                    <div class="eng-legend">
                        <span><span class="eng-key" style="background: var(--s1)"></span>Signed-in</span>
                        <span><span class="eng-key" style="background: var(--s2)"></span>Guests</span>
                    </div>
                </div>
                @include('engagement::partials.timeline')
            </section>

            <div class="eng-grid">
                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Most used</h2></div>
                    @include('engagement::partials.operations', ['rows' => $popular, 'columns' => ['calls' => 'Calls', 'visitors' => 'Visitors'], 'bar' => true])
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Least used</h2></div>
                    @include('engagement::partials.operations', ['rows' => $rare, 'columns' => ['calls' => 'Calls', 'visitors' => 'Visitors']])

                    @if ($unused !== null)
                        <details class="eng-details">
                            <summary>{{ count($unused) }} GraphQL operations were not called at all in this period</summary>
                            <div class="eng-chips">
                                @foreach ($unused as $operation)
                                    <span class="eng-chip">{{ $operation['name'] }} <span class="eng-muted">{{ $operation['type'] }}</span></span>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Failing most</h2></div>
                    @include('engagement::partials.operations', ['rows' => $failing, 'columns' => ['errors' => 'Errors', 'calls' => 'Calls'], 'empty' => 'No failures in this period.'])
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Slowest</h2><span class="eng-muted">At least 5 calls</span></div>
                    @include('engagement::partials.operations', ['rows' => $slow, 'columns' => ['p95_ms' => 'p95 ms', 'avg_ms' => 'Avg ms']])
                </section>
            </div>

            <section class="eng-card">
                <div class="eng-card-head">
                    <h2 class="eng-card-title">When clients are active</h2>
                    <span class="eng-muted">Calls by weekday and hour ({{ config('app.timezone') }}); darker is busier</span>
                </div>
                @php($busiest = max(1, ...array_map('max', $heatmap)))
                <div class="eng-scroll">
                    <div class="eng-heat">
                        @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $day => $name)
                            <span>{{ $name }}</span>
                            @foreach ($heatmap[$day] as $hour => $calls)
                                <div class="eng-cell" title="{{ $name }} {{ sprintf('%02d:00', $hour) }}: {{ number_format($calls) }} calls"
                                     @if ($calls > 0) style="background: color-mix(in srgb, var(--s1) {{ 15 + (int) round($calls / $busiest * 85) }}%, var(--surface))" @endif></div>
                            @endforeach
                        @endforeach
                        <span></span>
                        @for ($hour = 0; $hour < 24; $hour++)
                            <span>{{ $hour % 3 === 0 ? $hour : '' }}</span>
                        @endfor
                    </div>
                </div>
            </section>

            <div class="eng-grid">
                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Most active users</h2></div>
                    @if ($topUsers === [])
                        <p class="eng-empty">No signed-in activity in this period.</p>
                    @else
                        <div class="eng-scroll">
                            <table class="eng-table">
                                <thead><tr><th>User</th><th class="num">Calls</th><th class="num">Operations used</th><th class="num">Last seen</th></tr></thead>
                                <tbody>
                                    @foreach ($topUsers as $user)
                                        <tr>
                                            <td><span class="eng-name" dir="auto">{{ $user->label }}</span> <span class="eng-muted">#{{ $user->user_id }}</span></td>
                                            <td class="num">{{ number_format($user->calls) }}</td>
                                            <td class="num">{{ number_format($user->features) }}</td>
                                            <td class="num">{{ \Illuminate\Support\Carbon::parse($user->last_seen)->diffForHumans() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Platforms</h2></div>
                    @if ($platforms === [])
                        <p class="eng-empty">No data in this period.</p>
                    @else
                        @php($most = max(array_map(fn ($p) => (int) $p->calls, $platforms)) ?: 1)
                        <table class="eng-table">
                            <thead><tr><th>Platform</th><th class="num">Calls</th><th class="num">Visitors</th></tr></thead>
                            <tbody>
                                @foreach ($platforms as $platform)
                                    <tr>
                                        <td style="width: 60%">
                                            <span class="eng-name">{{ $platform->label }}</span>
                                            <div class="eng-bar" style="width: {{ round($platform->calls / $most * 100, 1) }}%"></div>
                                        </td>
                                        <td class="num">{{ number_format($platform->calls) }}</td>
                                        <td class="num">{{ number_format($platform->visitors) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
