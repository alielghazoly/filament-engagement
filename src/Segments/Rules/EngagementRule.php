<?php

namespace Uniparticle\FilamentEngagement\Segments\Rules;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Uniparticle\FilamentEngagement\Contracts\SegmentRule;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Segments\Window;

/** Users who saw, tapped, opened ... something in the apps. */
class EngagementRule implements SegmentRule
{
    public function label(): string
    {
        return 'Did something in the app';
    }

    public function validation(): array
    {
        return [
            'action'       => ['required', 'string', Rule::in($this->actions())],
            'section'      => ['nullable', 'string', Rule::in($this->sections())],
            'content_type' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/D'],
            'content_id'   => ['nullable', 'regex:/^[A-Za-z0-9._:\-]{1,64}$/D'],
            'campaign_id'  => ['nullable', 'regex:/^[A-Za-z0-9._:\-]{1,64}$/D'],
            'min_times'    => ['nullable', 'integer', 'min:1', 'max:1000'],
        ] + Window::validation();
    }

    public function fields(): array
    {
        $options = fn (array $values) => array_combine($values, $values);

        return [
            Select::make('action')->options($options($this->actions()))->required(),
            Select::make('section')->label('Area of the app')->options($options($this->sections())),
            TextInput::make('content_type')->label('Content type')->placeholder('offer_banner, news, popup …'),
            TextInput::make('content_id')->label('Content ID'),
            TextInput::make('campaign_id')->label('Campaign ID'),
            TextInput::make('min_times')->label('At least … times')->numeric()->minValue(1),
            ...Window::fields(),
        ];
    }

    public function users(array $settings): Builder
    {
        $query = DB::connection(config('engagement.connection'))
            ->table((new AppEvent())->getTable())
            ->select('user_id')
            ->whereNotNull('user_id')
            ->whereIn('user_guard', config('engagement.guards'))
            ->where('action', $settings['action']);

        // stored events use the stored type, whatever name the apps know it by
        if (isset($settings['content_type'])) {
            $type = $settings['content_type'];
            $query->where('content_type', config("engagement.content_types.{$type}.stored_as") ?? $type);
        }

        foreach (['section', 'content_id', 'campaign_id'] as $column) {
            if (isset($settings[$column])) {
                $query->where($column, (string) $settings[$column]);
            }
        }

        Window::apply($query, 'occurred_at', $settings);

        return $query->groupBy('user_id')->havingRaw('count(*) >= ?', [(int) ($settings['min_times'] ?? 1)]);
    }

    /** @return array<int, string> */
    private function actions(): array
    {
        return collect((array) config('engagement.catalog'))->pluck('action')->push('open')->unique()->sort()->values()->all();
    }

    /** @return array<int, string> */
    private function sections(): array
    {
        return collect((array) config('engagement.catalog'))->pluck('section')
            ->merge(collect(config('engagement.usage.enabled') ? (array) config('engagement.track') : [])->pluck('section'))
            ->filter()->unique()->sort()->values()->all();
    }
}
