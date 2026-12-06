<x-filament-panels::page>
    @include('engagement::partials.styles')

    <div class="eng">
        <div class="eng-toolbar">
            <div class="eng-segment" role="group" aria-label="Report">
                @foreach ($tabs as $name => $title)
                    <button type="button" wire:click="$set('report', '{{ $name }}')"
                            aria-pressed="{{ $current === $name ? 'true' : 'false' }}">{{ $title }}</button>
                @endforeach
            </div>
        </div>

        <div class="eng-toolbar">
            <div class="eng-segment" role="group" aria-label="Period">
                @foreach ($periods as $value => $label)
                    <button type="button" wire:click="$set('period', '{{ $value }}')"
                            aria-pressed="{{ $period === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>

            @if ($period === 'custom')
                <div class="eng-segment" role="group" aria-label="Custom dates" style="align-items:center;padding:3px .5rem;gap:.4rem">
                    <input type="date" wire:model.live.debounce.600ms="from" value="{{ $range[0] }}" max="{{ $range[1] }}" aria-label="From"
                           style="background:transparent;font-size:.8rem;color:var(--ink)">
                    <span class="eng-muted">to</span>
                    <input type="date" wire:model.live.debounce.600ms="to" value="{{ $range[1] }}" aria-label="To"
                           style="background:transparent;font-size:.8rem;color:var(--ink)">
                </div>
            @endif

            @if ($intervals !== [])
                <div class="eng-segment" role="group" aria-label="Group by">
                    @foreach ($intervals as $value => $label)
                        <button type="button" wire:click="$set('interval', '{{ $value }}')"
                                aria-pressed="{{ $interval === $value ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif

            @if ($communities !== [])
                <div class="eng-segment" role="group" aria-label="Community">
                    <button type="button" wire:click="$set('community', 'all')" aria-pressed="{{ $community === 'all' ? 'true' : 'false' }}">All communities</button>
                    @foreach ($communities as $item)
                        <button type="button" wire:click="$set('community', '{{ $item['id'] }}')"
                                aria-pressed="{{ (string) $community === (string) $item['id'] ? 'true' : 'false' }}">{{ $item['name'] }}</button>
                    @endforeach
                </div>
            @endif

            <div class="eng-segment" role="group" aria-label="Comparison">
                <button type="button" wire:click="$toggle('compare')" aria-pressed="{{ $compare ? 'true' : 'false' }}">Compare with previous period</button>
            </div>

            <x-filament::button color="gray" size="sm" icon="heroicon-m-arrow-path" wire:click="$refresh">Refresh</x-filament::button>
            <x-filament::loading-indicator class="h-5 w-5" wire:loading />
        </div>

        <div class="eng" wire:loading.class="opacity-60">
            @if ($description)
                <p class="eng-muted">
                    {{ $description }}
                    <br>Showing {{ $range[0] }} to {{ $range[1] }}@if ($earlier), compared with {{ $earlier[0] }} to {{ $earlier[1] }}@endif.
                    @if ($period === 'custom') Up to {{ $maxDays }} days. @endif
                </p>
            @endif

            @if ($error)
                <div class="eng-card eng-notice"><strong class="eng-error">{{ $error }}</strong></div>
            @elseif ($data === null)
                <div class="eng-card eng-notice">No business reports are registered. Add them under <code>business</code> in <code>config/engagement.php</code>.</div>
            @else
                @unless (\Uniparticle\FilamentEngagement\Reports\BusinessView::hasActivity($data))
                    <div class="eng-card eng-notice">
                        <strong>No activity yet.</strong> Nothing was recorded for this selection. Figures appear here as soon as the records exist.
                    </div>
                @endunless

                @include('engagement::partials.business-node', ['data' => $data, 'previous' => $previous, 'lowerIsBetter' => $lowerIsBetter, 'snapshots' => $snapshots, 'title' => null, 'depth' => 0])
            @endif
        </div>
    </div>
</x-filament-panels::page>
