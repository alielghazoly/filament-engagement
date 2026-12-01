<?php

namespace Uniparticle\FilamentEngagement\Segments;

use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;

/**
 * "When" for a segment rule: the last N days (which moves forward at every refresh),
 * or fixed dates, or no limit.
 */
class Window
{
    /** @return array<string, array<int, string>> */
    public static function validation(): array
    {
        return [
            'days' => ['nullable', 'integer', 'min:1', 'max:730', 'prohibits:from,to'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return array<int, \Filament\Forms\Components\Component> */
    public static function fields(): array
    {
        return [
            TextInput::make('days')->label('In the last … days')->numeric()->minValue(1)->maxValue(730)
                ->helperText('Or choose dates instead.'),
            DatePicker::make('from')->label('From date')->format('Y-m-d'),
            DatePicker::make('to')->label('To date')->format('Y-m-d'),
        ];
    }

    /** @param array<string, mixed> $settings */
    public static function apply(Builder $query, string|Expression $column, array $settings): Builder
    {
        $from = isset($settings['days'])
            ? CarbonImmutable::today()->subDays((int) $settings['days'] - 1)->toDateString()
            : ($settings['from'] ?? null);

        if ($from !== null) {
            $query->where($column, '>=', "{$from} 00:00:00");
        }

        if (isset($settings['to'])) {
            $query->where($column, '<', CarbonImmutable::parse($settings['to'])->addDay()->toDateString() . ' 00:00:00');
        }

        return $query;
    }
}
