<x-filament-panels::page>
    @include('engagement::partials.styles')

    <div class="eng">
        <div class="eng-toolbar">
            @foreach ([
                'period' => array_map(fn ($p) => $p[0], \Uniparticle\FilamentEngagement\Reports\EventsOverview::PERIODS),
                'platform' => \Uniparticle\FilamentEngagement\Reports\EventsOverview::platforms(),
                'audience' => \Uniparticle\FilamentEngagement\Reports\EventsOverview::AUDIENCES,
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
            @unless ($hasEvents)
                <div class="eng-card eng-notice">
                    <strong>No events yet.</strong> Nothing was received for this selection. Events appear here once the apps send them
                    with the <code>trackEvents</code> mutation.
                </div>
            @endunless

            <section class="eng-stats">
                @foreach ([
                    'events' => ['Events', 'up-good', ''],
                    'visitors' => ['Unique visitors', 'up-good', ''],
                    'users' => ['Signed-in users', 'up-good', ''],
                    'guests' => ['Anonymous visitors', '', ''],
                    'impressions' => ['Impressions', 'up-good', ''],
                    'clicks' => ['Clicks', 'up-good', ''],
                    'ctr' => ['Click rate (CTR)', 'up-good', '%'],
                ] as $key => [$label, $tone, $suffix])
                    @php($stat = $summary[$key])
                    <div class="eng-card">
                        <div class="eng-stat-label">{{ $label }}</div>
                        <div class="eng-stat-value">{{ $stat['value'] === null ? '—' : ($key === 'ctr' ? $stat['value'] : number_format($stat['value'])) }}{{ $stat['value'] === null ? '' : $suffix }}</div>
                        @if ($stat['change'] === null)
                            <div class="eng-delta">No earlier data</div>
                        @else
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
                    <div><span class="eng-stat-label">Sent events on 2+ days (selected period)</span><strong>{{ number_format($repeat) }}</strong></div>
                </div>
                <p class="eng-muted" style="margin-top: .75rem">A user counts as active when the app sent an event for them.</p>
            </section>

            <section class="eng-card">
                <div class="eng-card-head">
                    <h2 class="eng-card-title">Events over time</h2>
                    <div class="eng-legend">
                        <span><span class="eng-key" style="background: var(--s1)"></span>Signed-in</span>
                        <span><span class="eng-key" style="background: var(--s2)"></span>Guests</span>
                    </div>
                </div>
                @include('engagement::partials.timeline', ['unit' => 'events'])
            </section>

            <div class="eng-grid">
                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Most sent events</h2></div>
                    @include('engagement::partials.event-names', ['rows' => $popular, 'bar' => true])
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Least sent events</h2></div>
                    @include('engagement::partials.event-names', ['rows' => $rare])

                    @if ($silent !== [])
                        <details class="eng-details">
                            <summary>{{ count($silent) }} events in the catalog were not sent at all in this period</summary>
                            <div class="eng-chips">
                                @foreach ($silent as $event)
                                    <span class="eng-chip">{{ $event['name'] }} @if ($event['section'])<span class="eng-muted">{{ $event['section'] }}</span>@endif</span>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Top content</h2><span class="eng-muted">Most events</span></div>
                    @if ($content === [])
                        <p class="eng-empty">No content events in this period.</p>
                    @else
                        <div class="eng-scroll">
                            <table class="eng-table">
                                <thead><tr><th>Content</th><th class="num">Impressions</th><th class="num">Clicks</th><th class="num">CTR</th></tr></thead>
                                <tbody>
                                    @foreach ($content as $item)
                                        <tr>
                                            <td>
                                                <span class="eng-tag">{{ $item['content_type'] }}</span><span class="eng-name" dir="auto">{{ $item['title'] ?? '#' . $item['content_id'] }}</span>
                                                @if ($item['title'])<span class="eng-muted">#{{ $item['content_id'] }}</span>@endif
                                            </td>
                                            <td class="num">{{ number_format($item['impressions']) }}</td>
                                            <td class="num">{{ number_format($item['clicks']) }}</td>
                                            <td class="num">{{ $item['ctr'] === null ? '—' : $item['ctr'] . '%' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Areas of the app</h2></div>
                    @if ($sections === [])
                        <p class="eng-empty">No data in this period.</p>
                    @else
                        @php($most = max(array_map(fn ($s) => (int) $s->events, $sections)) ?: 1)
                        <div class="eng-scroll">
                            <table class="eng-table">
                                <thead><tr><th>Area</th><th class="num">Events</th><th class="num">Visitors</th><th class="num">CTR</th></tr></thead>
                                <tbody>
                                    @foreach ($sections as $section)
                                        <tr>
                                            <td style="width: 45%">
                                                <span class="eng-name">{{ $section->label }}</span>
                                                <div class="eng-bar" style="width: {{ round($section->events / $most * 100, 1) }}%"></div>
                                            </td>
                                            <td class="num">{{ number_format($section->events) }}</td>
                                            <td class="num">{{ number_format($section->visitors) }}</td>
                                            <td class="num">{{ $section->ctr === null ? '—' : $section->ctr . '%' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>

            <section class="eng-card">
                <div class="eng-card-head">
                    <h2 class="eng-card-title">When users are active</h2>
                    <span class="eng-muted">Events by weekday and hour ({{ config('app.timezone') }}); darker is busier</span>
                </div>
                @php($busiest = max(1, ...array_map('max', $heatmap)))
                <div class="eng-scroll">
                    <div class="eng-heat">
                        @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $day => $name)
                            <span>{{ $name }}</span>
                            @foreach ($heatmap[$day] as $hour => $events)
                                <div class="eng-cell" title="{{ $name }} {{ sprintf('%02d:00', $hour) }}: {{ number_format($events) }} events"
                                     @if ($events > 0) style="background: color-mix(in srgb, var(--s1) {{ 15 + (int) round($events / $busiest * 85) }}%, var(--surface))" @endif></div>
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
                        <p class="eng-empty">No signed-in events in this period.</p>
                    @else
                        <div class="eng-scroll">
                            <table class="eng-table">
                                <thead><tr><th>User</th><th class="num">Events</th><th class="num">Event types</th><th class="num">Last seen</th></tr></thead>
                                <tbody>
                                    @foreach ($topUsers as $user)
                                        <tr>
                                            <td><span class="eng-name" dir="auto">{{ $user->label }}</span> <span class="eng-muted">#{{ $user->user_id }}</span></td>
                                            <td class="num">{{ number_format($user->events) }}</td>
                                            <td class="num">{{ number_format($user->kinds) }}</td>
                                            <td class="num">{{ \Illuminate\Support\Carbon::parse($user->last_seen)->diffForHumans() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="eng-card">
                    <div class="eng-card-head"><h2 class="eng-card-title">Platforms and app versions</h2></div>
                    @if ($versions === [])
                        <p class="eng-empty">No data in this period.</p>
                    @else
                        @php($most = max(array_map(fn ($v) => (int) $v->events, $versions)) ?: 1)
                        <table class="eng-table">
                            <thead><tr><th>Platform and version</th><th class="num">Events</th><th class="num">Visitors</th></tr></thead>
                            <tbody>
                                @foreach ($versions as $version)
                                    <tr>
                                        <td style="width: 60%">
                                            <span class="eng-name">{{ $version->label }}</span>
                                            <div class="eng-bar" style="width: {{ round($version->events / $most * 100, 1) }}%"></div>
                                        </td>
                                        <td class="num">{{ number_format($version->events) }}</td>
                                        <td class="num">{{ number_format($version->visitors) }}</td>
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
