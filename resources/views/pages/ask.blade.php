<x-filament-panels::page>
    @include('engagement::partials.styles')

    <div class="eng">
        @if ($problem = $this->setupProblem())
            <div class="eng-card eng-notice">
                <strong>Setup needed.</strong> {{ $problem }}
            </div>
        @endif

        <div class="eng-card">
            <form wire:submit="ask" class="eng-ask">
                <label for="eng-question" class="eng-card-title">Ask a question about how clients use the app</label>
                <textarea id="eng-question" rows="3" maxlength="500" wire:model="question"
                          placeholder="For example: which page was visited the most yesterday?"
                          x-on:keydown.ctrl.enter.prevent="$wire.ask()"
                          x-on:keydown.meta.enter.prevent="$wire.ask()"></textarea>
                @error('question') <p class="eng-error">{{ $message }}</p> @enderror

                <div class="eng-ask-actions">
                    <span class="eng-muted">Questions and query results are sent to {{ $this->aiCompany() }}. User names are not.</span>
                    <x-filament::button type="submit" icon="heroicon-m-sparkles" wire:loading.attr="disabled" wire:target="ask,useSuggestion">
                        Ask
                    </x-filament::button>
                </div>
            </form>

            <div class="eng-chips">
                @foreach ($this->suggestions() as $index => $suggestion)
                    <button type="button" class="eng-chip" dir="auto" wire:click="useSuggestion({{ $index }})"
                            wire:loading.attr="disabled" wire:target="ask,useSuggestion">{{ $suggestion }}</button>
                @endforeach
            </div>
        </div>

        <div class="eng-card eng-thinking" wire:loading.flex wire:target="ask,useSuggestion">
            <x-filament::loading-indicator class="h-5 w-5" />
            <span>Querying your data…</span>
        </div>

        @foreach ($history as $entry)
            <article class="eng-card" wire:key="answer-{{ count($history) - $loop->index }}-{{ md5($entry['question']) }}">
                <h3 class="eng-question" dir="auto">{{ $entry['question'] }}</h3>

                @if ($entry['error'])
                    <p class="eng-error">{{ $entry['error'] }}</p>
                @else
                    <div class="eng-answer" dir="auto">{!! $this->renderAnswer($entry['answer']) !!}</div>

                    @if (! empty($entry['result']['rows']))
                        @php($result = $this->withNames($entry['result']))
                        <div class="eng-scroll">
                            <table class="eng-table">
                                <thead>
                                    <tr>
                                        @foreach ($result['columns'] as $column)
                                            <th>{{ ucfirst(str_replace('_', ' ', $column)) }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (array_slice($result['rows'], 0, 50) as $row)
                                        <tr>
                                            @foreach ($result['columns'] as $column)
                                                @php($value = $row[$column] ?? null)
                                                <td dir="auto">{{ is_bool($value) ? ($value ? 'yes' : 'no') : ($value ?? '—') }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if (count($result['rows']) > 50 || $result['truncated'])
                            <p class="eng-muted">Only the first rows are shown.</p>
                        @endif
                    @endif

                    @if ($entry['queries'])
                        <details class="eng-details">
                            <summary>SQL used ({{ count($entry['queries']) }})</summary>
                            @foreach ($entry['queries'] as $query)
                                <pre dir="ltr">{{ $query }}</pre>
                            @endforeach
                        </details>
                    @endif
                @endif
            </article>
        @endforeach
    </div>
</x-filament-panels::page>
