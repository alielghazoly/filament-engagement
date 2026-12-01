<x-filament-panels::page>
    @include('engagement::partials.styles')

    <div class="eng">
        @if ($problem = $this->setupProblem())
            <div class="eng-card">{{ $problem }}</div>
        @endif

        {{ $this->form }}

        @if ($stats = $this->stats())
            <div class="eng-stats">
                <div class="eng-card">
                    <div class="eng-stat-label">Signed-in users</div>
                    <div class="eng-stat-value">{{ number_format($stats['users']) }}</div>
                    <div class="eng-delta">can be notified</div>
                </div>
                @if ($stats['reachable'] !== null)
                    <div class="eng-card">
                        <div class="eng-stat-label">With a device for push</div>
                        <div class="eng-stat-value">{{ number_format($stats['reachable']) }}</div>
                        <div class="eng-delta">others see it in the app only</div>
                    </div>
                @endif
                <div class="eng-card">
                    <div class="eng-stat-label">Anonymous visitors</div>
                    <div class="eng-stat-value">{{ number_format($stats['anonymous']) }}</div>
                    <div class="eng-delta">cannot be notified</div>
                </div>
            </div>
        @endif

        {{ $this->table }}
    </div>
</x-filament-panels::page>
