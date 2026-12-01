<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Uniparticle\FilamentEngagement\Contracts\UserDirectory;

/** The validated parameters of one report request. */
class ReportQuery
{
    private const IDENTIFIER = '/^[A-Za-z0-9._:\-]{1,64}$/D';

    private const SLUG = '/^[a-z][a-z0-9_]{0,63}$/D';

    public const ANY_WORD = '/^[A-Za-z0-9_\-]{1,64}$/D';

    public const NUMBER = '/^[1-9][0-9]{0,17}$/D';

    private const VERSION = '/^[A-Za-z0-9._+\-]{1,32}$/D';

    private const MAX_VALUES = 50;

    /** request parameter => [events column, pattern] */
    public const COLUMN_FILTERS = [
        'platform'     => ['platform', self::SLUG],
        'app_version'  => ['app_version', self::VERSION],
        'name'         => ['name', self::SLUG],
        'action'       => ['action', self::SLUG],
        'section'      => ['section', self::SLUG],
        'screen'       => ['screen_name', null],
        'content_type' => ['content_type', self::SLUG],
        'content_id'   => ['content_id', self::IDENTIFIER],
        'campaign_id'  => ['campaign_id', self::IDENTIFIER],
    ];

    private const ID_FILTERS = ['user_id', 'community', 'unit'];

    /**
     * @param array<string, array<int, string|int>> $filters  only the filters that were given
     * @param array<string, string|int> $options             the endpoint's own parameters
     */
    private function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly string $audience,
        public readonly array $filters,
        public readonly array $options,
    ) {}

    /**
     * @param array<string, mixed> $input
     * @param array<string, array{0: array<int, string>|int, 1: string|int}> $options
     *        the endpoint's own parameters: name => [allowed values, or the highest number, default]
     * @return self|array<string, array<int, string>>  the query, or the errors by parameter
     */
    public static function parse(array $input, array $options = []): self|array
    {
        $errors = [];
        $known = array_merge(['from', 'to', 'audience'], array_keys(self::COLUMN_FILTERS), self::ID_FILTERS, array_keys($options));

        // a misspelt filter must not silently return unfiltered figures
        foreach (array_diff(array_keys($input), $known) as $unknown) {
            $errors[mb_substr((string) $unknown, 0, 40)][] = 'Unknown parameter.';
        }

        [$from, $to] = self::period($input, $errors);

        $audience = $input['audience'] ?? 'all';
        if (! in_array($audience, ['all', 'users', 'guests'], true)) {
            $errors['audience'][] = 'Must be all, users or guests.';
        }

        $filters = [];

        foreach (self::COLUMN_FILTERS as $name => [, $pattern]) {
            $values = self::values($input[$name] ?? null, $name, $pattern, $errors);
            $values === [] ?: $filters[$name] = $values;
        }

        foreach (self::ID_FILTERS as $name) {
            $values = self::values($input[$name] ?? null, $name, self::NUMBER, $errors);
            $values === [] ?: $filters[$name] = array_map('intval', $values);
        }

        if ((isset($filters['community']) || isset($filters['unit']))) {
            $problem = self::directoryProblem();
            if ($problem !== null) {
                $errors[isset($filters['community']) ? 'community' : 'unit'][] = $problem;
            }
        }

        $chosen = [];

        foreach ($options as $name => [$allowed, $default]) {
            $value = $input[$name] ?? $default;

            if (is_array($allowed)) {
                if (! in_array($value, $allowed, true)) {
                    $errors[$name][] = 'Must be one of: ' . implode(', ', $allowed) . '.';
                }
            } elseif (! (is_int($value) || (is_string($value) && preg_match(self::NUMBER, $value))) || (int) $value > $allowed) {
                $errors[$name][] = "Must be a number from 1 to {$allowed}.";
            } else {
                $value = (int) $value;
            }

            $chosen[$name] = $value;
        }

        return $errors !== [] ? $errors : new self($from, $to, $audience, $filters, $chosen);
    }

    /**
     * The "from" and "to" dates, both included. Defaults to the last default_days days.
     *
     * @param array<string, mixed> $input
     * @param array<string, array<int, string>> $errors
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function period(array $input, array &$errors): array
    {
        $to = self::date($input['to'] ?? null, CarbonImmutable::today(), 'to', $errors);
        $days = (int) config('engagement.reports.default_days');
        $from = self::date($input['from'] ?? null, $to->subDays($days - 1), 'from', $errors);

        if (! isset($errors['from']) && ! isset($errors['to'])) {
            $max = (int) config('engagement.reports.max_days');

            if ($from->gt($to)) {
                $errors['from'][] = 'Must not be after "to".';
            } elseif ($from->diffInDays($to) >= $max) {
                $errors['from'][] = "The period may be at most {$max} days.";
            }
        }

        return [$from, $to];
    }

    /** Why community and unit reporting is not possible, or null. */
    public static function directoryProblem(): ?string
    {
        if (self::directory() === null) {
            return 'Community and unit data is not configured.';
        }

        $events = DB::connection(config('engagement.connection'))->getName();

        return $events === DB::connection()->getName()
            ? null
            : 'Community and unit data needs the analytics tables on the same database as your users.';
    }

    public static function directory(): ?UserDirectory
    {
        $class = config('engagement.users.directory');

        return $class ? app($class) : null;
    }

    /** What was applied, echoed back with every report. */
    public function describe(): array
    {
        return [
            'from'     => $this->from->toDateString(),
            'to'       => $this->to->toDateString(),
            'timezone' => config('app.timezone'),
            'audience' => $this->audience,
            'filters'  => (object) $this->filters,
        ];
    }

    /** @param array<string, array<int, string>> $errors */
    private static function date(mixed $value, CarbonImmutable $default, string $field, array &$errors): CarbonImmutable
    {
        if ($value === null) {
            return $default;
        }

        if (is_string($value) && preg_match('/^(20\d{2})-(\d{2})-(\d{2})$/D', $value, $match)
            && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        }

        $errors[$field][] = 'Must be a date written as YYYY-MM-DD.';

        return $default;
    }

    /**
     * One value, a comma separated list, or a repeated parameter (name[]=a&name[]=b).
     *
     * @param array<string, array<int, string>> $errors
     * @return array<int, string>
     */
    public static function values(mixed $value, string $field, ?string $pattern, array &$errors): array
    {
        if ($value === null) {
            return [];
        }

        // screen names are free text, so a comma is part of the name
        $values = is_string($value) && $pattern !== null ? explode(',', $value) : (is_array($value) ? $value : [$value]);
        $values = array_map(fn ($item) => is_int($item) ? (string) $item : $item, array_values($values));

        $valid = $values !== [] && count($values) <= self::MAX_VALUES;

        foreach ($values as $item) {
            $valid = $valid && is_string($item) && ($pattern !== null
                ? preg_match($pattern, $item) === 1
                : $item !== '' && mb_check_encoding($item, 'UTF-8') && mb_strlen($item) <= 100 && ! preg_match('/[\x00-\x1F\x7F]/', $item));
        }

        if (! $valid) {
            $errors[$field][] = 'Invalid value. Up to ' . self::MAX_VALUES . ' values.';

            return [];
        }

        return array_values(array_unique($values));
    }
}
