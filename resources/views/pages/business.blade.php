<x-filament-panels::page>
    @include('engagement::partials.styles')

    <div class="eng" x-data="{
            tip: '', x: 0, y: 0, shown: false,
            open(e) {
                const el = e.target.closest ? e.target.closest('[data-tip]') : null;
                if (! el || ! el.dataset.tip) { this.shown = false; return; }
                this.tip = el.dataset.tip;
                this.shown = true;
                this.$nextTick(() => {
                    const box = el.getBoundingClientRect(), tip = this.$refs.tooltip;
                    this.x = Math.max(8, Math.min(box.left + box.width / 2 - tip.offsetWidth / 2, window.innerWidth - tip.offsetWidth - 8));
                    this.y = box.top - tip.offsetHeight - 8 < 8 ? box.bottom + 8 : box.top - tip.offsetHeight - 8;
                });
            },
            close(e) {
                const el = e.target.closest ? e.target.closest('[data-tip]') : null;
                if (el && e.relatedTarget && el.contains(e.relatedTarget)) { return; }
                this.shown = false;
            },
        }"
        x-on:mouseover="open($event)" x-on:mouseout="close($event)" x-on:focusin="open($event)" x-on:focusout="close($event)" x-on:scroll.window="shown = false">
        <div class="eng-tooltip" x-ref="tooltip" x-show="shown" x-cloak role="tooltip" :style="`left: ${x}px; top: ${y}px`" x-text="tip"></div>

        <div class="eng-toolbar">
            <div class="eng-segment" role="group" aria-label="Report">
                @foreach ($tabs as $name => $title)
                    <button type="button" wire:click="$set('report', '{{ $name }}')" data-tip="{{ $reportHints[$name] ?? '' }}"
                            aria-pressed="{{ $current === $name ? 'true' : 'false' }}">{{ $title }}</button>
                @endforeach
            </div>
        </div>

        <div class="eng-toolbar">
            <div class="eng-segment" role="group" aria-label="Period">
                @foreach ($periods as $value => $label)
                    <button type="button" wire:click="$set('period', '{{ $value }}')" data-tip="{{ $pageHints['period.' . $value] }}"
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
                        <button type="button" wire:click="$set('interval', '{{ $value }}')" data-tip="{{ $pageHints['interval.' . $value] }}"
                                aria-pressed="{{ $interval === $value ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif

            @if ($communities !== [])
                <div class="eng-segment" role="group" aria-label="Community">
                    <button type="button" wire:click="$set('community', 'all')" data-tip="{{ $pageHints['community'] }}" aria-pressed="{{ $community === 'all' ? 'true' : 'false' }}">All communities</button>
                    @foreach ($communities as $item)
                        <button type="button" wire:click="$set('community', '{{ $item['id'] }}')" data-tip="{{ $pageHints['community'] }}"
                                aria-pressed="{{ (string) $community === (string) $item['id'] ? 'true' : 'false' }}">{{ $item['name'] }}</button>
                    @endforeach
                </div>
            @endif

            <div class="eng-segment" role="group" aria-label="Comparison">
                <button type="button" wire:click="$toggle('compare')" data-tip="{{ $pageHints['compare'] }}" aria-pressed="{{ $compare ? 'true' : 'false' }}">Compare with previous period</button>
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

                @include('engagement::partials.business-node', ['data' => $data, 'previous' => $previous, 'lowerIsBetter' => $lowerIsBetter, 'snapshots' => $snapshots, 'hints' => $hints, 'path' => '', 'title' => null, 'depth' => 0])
            @endif
        </div>
    </div>
</x-filament-panels::page>
