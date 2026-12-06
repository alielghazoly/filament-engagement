<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Illuminate\Support\Str;

/** Helpers that turn whatever a business report returns into something readable on a page. */
class BusinessView
{
    /** "points_earned" becomes "Points earned". */
    public static function label(string|int $key): string
    {
        return Str::of((string) $key)->replace(['_', '-'], ' ')->trim()->lower()->ucfirst()->toString();
    }

    public static function format(string|int $key, mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_int($value)) {
            return number_format($value);
        }

        if (is_float($value)) {
            $text = rtrim(rtrim(number_format($value, 2), '0'), '.');

            return $text . (str_ends_with((string) $key, '_rate') ? '%' : '');
        }

        return is_scalar($value) ? (string) $value : json_encode($value);
    }

    /**
     * What a piece of a report is: "stats" (name => number), "timeline" (rows with a period), "table" (rows),
     * "notes" (plain sentences), "empty" or "sections" (names holding more pieces).
     */
    public static function kind(mixed $data): string
    {
        if (! is_array($data) || $data === []) {
            return 'empty';
        }

        if (array_is_list($data)) {
            if (! is_array($data[0])) {
                return 'notes';
            }

            return array_key_exists('period', $data[0]) ? 'timeline' : 'table';
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                return 'sections';
            }
        }

        return 'stats';
    }

    /** The first numeric column of a timeline, which is the one that gets the chart. */
    public static function series(array $rows): ?string
    {
        foreach ($rows[0] ?? [] as $key => $value) {
            if ($key !== 'period' && (is_int($value) || is_float($value))) {
                return (string) $key;
            }
        }

        return null;
    }

    /** @return array<int, string> the numeric columns of a timeline */
    public static function series_all(array $rows): array
    {
        return array_values(array_filter(
            array_keys($rows[0] ?? []),
            fn ($key) => $key !== 'period' && (is_int($rows[0][$key]) || is_float($rows[0][$key])),
        ));
    }

    /** Percent change from the earlier value to the current one, or null when there is nothing to compare. */
    public static function change(mixed $current, mixed $previous): ?float
    {
        if (! is_numeric($current) || ! is_numeric($previous) || (float) $previous == 0.0) {
            return null;
        }

        return round(((float) $current - (float) $previous) / abs((float) $previous) * 100, 1);
    }

    /** "up-good", "up-bad" or "" (no colour), for a change in a figure where lower can be better. */
    public static function tone(string|int $key, ?float $change, array $lowerIsBetter): string
    {
        if ($change === null || $change == 0.0 || $lowerIsBetter === []) {
            return '';
        }

        $good = ($change > 0) !== in_array((string) $key, $lowerIsBetter, true);

        return $good ? 'up-good' : 'up-bad';
    }

    /** True when at least one figure in the report is above zero. */
    public static function hasActivity(mixed $data): bool
    {
        if (is_array($data)) {
            foreach ($data as $value) {
                if (self::hasActivity($value)) {
                    return true;
                }
            }

            return false;
        }

        return is_numeric($data) && (float) $data != 0.0;
    }

    /**
     * The explanation for a label, from the report's `explanations()`. For a figure called "sent" inside "gate.timeline"
     * it tries "gate.timeline.sent", then "gate.sent", then "sent", so one entry can cover a card and its chart chip.
     *
     * @param array<string, string> $hints
     */
    public static function hint(array $hints, string $path, string|int $key): ?string
    {
        if ($hints === []) {
            return null;
        }

        $segments = $path === '' ? [] : explode('.', $path);

        for ($length = count($segments); $length >= 0; $length--) {
            $name = implode('.', [...array_slice($segments, 0, $length), $key]);

            if (isset($hints[$name]) && $hints[$name] !== '') {
                return $hints[$name];
            }
        }

        return null;
    }
}
