<x-filament-panels::page>
    @include('engagement::partials.styles')

    @if ($problem = $this->setupProblem())
        <div class="eng"><div class="eng-card">{{ $problem }}</div></div>
    @else
        {{ $this->table }}
    @endif
</x-filament-panels::page>
