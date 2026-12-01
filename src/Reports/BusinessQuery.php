<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/** The validated parameters of one business report request. */
class BusinessQuery
{
    /** day, week or month: the report has a timeline */
    public const INTERVAL = 'interval';

    /** how many rows a "most used" list returns */
    public const LIMIT = 'limit';

    private const INTERVALS = ['day', 'week', 'month'];

    private const MAX_LIMIT = 100;

    /**
     * @param array<int, int> $communities
     * @param array<int, int> $units
     * @param array<string, array<int, string>> $filters  the report's own filters that were given
     */
    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly array $communities,
        public readonly array $units,
        public readonly array $filters,
        public readonly string $interval,
        public readonly int $limit,
    ) {}

    /**
     * @param array<string, mixed> $input
     * @param array<string, array<int, string>|string> $parameters  see BusinessReport::parameters()
     * @return self|array<string, array<int, string>>  the query, or the errors by parameter
     */
    public static function parse(array $input, array $parameters): self|array
    {
        $errors = [];
        $known = array_merge(['from', 'to', 'community', 'unit'], array_keys($parameters));

        foreach (array_diff(array_keys($input), $known) as $unknown) {
            $errors[mb_substr((string) $unknown, 0, 40)][] = 'Unknown parameter.';
        }

        [$from, $to] = ReportQuery::period($input, $errors);

        $ids = [];
        foreach (['community', 'unit'] as $name) {
            $ids[$name] = array_map('intval', ReportQuery::values($input[$name] ?? null, $name, ReportQuery::NUMBER, $errors));
        }

        $filters = [];
        $interval = 'day';
        $limit = 10;

        foreach ($parameters as $name => $rule) {
            $value = $input[$name] ?? null;

            if ($value === null) {
                continue;
            }

            if ($rule === self::INTERVAL) {
                in_array($value, self::INTERVALS, true)
                    ? $interval = $value
                    : $errors[$name][] = 'Must be one of: ' . implode(', ', self::INTERVALS) . '.';
            } elseif ($rule === self::LIMIT) {
                is_scalar($value) && preg_match(ReportQuery::NUMBER, (string) $value) && (int) $value <= self::MAX_LIMIT
                    ? $limit = (int) $value
                    : $errors[$name][] = 'Must be a number from 1 to ' . self::MAX_LIMIT . '.';
            } elseif (is_array($rule)) {
                $values = ReportQuery::values($value, $name, ReportQuery::ANY_WORD, $errors);

                if (array_diff($values, $rule) !== []) {
                    $errors[$name][] = 'Must be among: ' . implode(', ', $rule) . '.';
                }

                $filters[$name] = $values;
            } else {
                $filters[$name] = ReportQuery::values($value, $name, $rule, $errors);
            }
        }

        return $errors !== []
            ? $errors
            : new self($from, $to, $ids['community'], $ids['unit'], $filters, $interval, $limit);
    }

    /** Limits a query to the period. The column may be any SQL expression written by your code. */
    public function within(Builder $query, string $column): Builder
    {
        return $query->whereRaw("{$column} >= ? and {$column} < ?", [$this->start(), $this->end()]);
    }

    public function start(): string
    {
        return $this->from->format('Y-m-d 00:00:00');
    }

    /** The first moment after the period. */
    public function end(): string
    {
        return $this->to->addDay()->format('Y-m-d 00:00:00');
    }

    /** SQL giving the first day of the interval a time falls in. */
    public function bucket(string $column): string
    {
        return "to_char(date_trunc('{$this->interval}', {$column}), 'YYYY-MM-DD')";
    }

    /** @return array<int, string>  the first day of every interval touched by the period, oldest first */
    public function periods(): array
    {
        $at = match ($this->interval) {
            'week'  => $this->from->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $this->from->startOfMonth(),
            default => $this->from,
        };

        $periods = [];

        while ($at <= $this->to) {
            $periods[] = $at->toDateString();
            $at = match ($this->interval) {
                'week'  => $at->addWeek(),
                'month' => $at->addMonth(),
                default => $at->addDay(),
            };
        }

        return $periods;
    }

    /** What was applied, echoed back with the report. */
    public function describe(): array
    {
        $filters = $this->filters
            + array_filter(['community' => $this->communities, 'unit' => $this->units]);

        return [
            'from'     => $this->from->toDateString(),
            'to'       => $this->to->toDateString(),
            'timezone' => config('app.timezone'),
            'filters'  => (object) $filters,
        ];
    }
}
