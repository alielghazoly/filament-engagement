<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Builder;
use Nuwave\Lighthouse\Schema\AST\ASTBuilder;
use Throwable;
use Uniparticle\FilamentEngagement\Models\EngagementEvent;

/** The dashboard queries (PostgreSQL). */
class UsageReport
{
    /** key => [label, hours, bucket] */
    public const PERIODS = [
        '24h' => ['Last 24 hours', 24, 'hour'],
        '7d'  => ['Last 7 days', 168, 'day'],
        '30d' => ['Last 30 days', 720, 'day'],
        '90d' => ['Last 90 days', 2160, 'day'],
    ];

    public const KINDS = [
        'all'      => 'All calls',
        'query'    => 'Queries',
        'mutation' => 'Mutations',
        'rest'     => 'REST',
    ];

    public const AUDIENCES = [
        'all'    => 'Everyone',
        'users'  => 'Signed-in',
        'guests' => 'Guests',
    ];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly string $bucket;

    private int $hours;

    public function __construct(
        string $period = '7d',
        private string $kind = 'all',
        private string $audience = 'all',
    ) {
        [, $this->hours, $this->bucket] = self::PERIODS[$period] ?? self::PERIODS['7d'];

        $this->to = CarbonImmutable::now();
        // start on a bucket boundary so the first point of the chart is complete
        $this->from = $this->bucket === 'hour'
            ? $this->to->subHours($this->hours - 1)->startOfHour()
            : $this->to->subDays(intdiv($this->hours, 24) - 1)->startOfDay();
    }

    /** @return array<string, array{value: float|int, previous: float|int, change: float|null}> */
    public function summary(): array
    {
        $length = $this->to->getTimestamp() - $this->from->getTimestamp();
        $current = $this->totals($this->from, $this->to);
        $previous = $this->totals($this->from->subSeconds($length + 1), $this->from->subSecond());

        $summary = [];
        foreach ($current as $key => $value) {
            $before = $previous[$key];
            $summary[$key] = [
                'value'    => $value,
                'previous' => $before,
                'change'   => $before > 0 ? round(($value - $before) / $before * 100, 1) : null,
            ];
        }

        return $summary;
    }

    /** @return array<string, float|int> */
    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->between($from, $to)->selectRaw(
            'count(*) as calls,
             count(distinct visitor_key) as visitors,
             count(distinct visitor_key) filter (where not is_guest) as users,
             count(distinct visitor_key) filter (where is_guest) as guests,
             coalesce(100.0 * count(*) filter (where not success) / nullif(count(*), 0), 0) as error_rate,
             coalesce(percentile_cont(0.95) within group (order by duration_ms), 0) as p95'
        )->first();

        return [
            'calls'      => (int) $row->calls,
            'visitors'   => (int) $row->visitors,
            'users'      => (int) $row->users,
            'guests'     => (int) $row->guests,
            'error_rate' => round((float) $row->error_rate, 2),
            'p95'        => (int) round((float) $row->p95),
        ];
    }

    /**
     * Daily / weekly / monthly active signed-in users, independent of the selected period.
     *
     * @return array{daily: int, weekly: int, monthly: int, stickiness: float}
     */
    public function activeUsers(): array
    {
        $count = 'count(distinct visitor_key) filter (where occurred_at >= ?)';

        $row = $this->filtered()
            ->where('is_guest', false)
            ->where('occurred_at', '>=', $this->format($this->to->subDays(30)))
            ->selectRaw("{$count} as daily, {$count} as weekly, count(distinct visitor_key) as monthly", [
                $this->format($this->to->subDay()),
                $this->format($this->to->subDays(7)),
            ])
            ->first();

        return [
            'daily'      => (int) $row->daily,
            'weekly'     => (int) $row->weekly,
            'monthly'    => (int) $row->monthly,
            'stickiness' => $row->monthly > 0 ? round($row->daily / $row->monthly * 100, 1) : 0.0,
        ];
    }

    /** Visitors in the period who came on two or more different days. */
    public function repeatVisitors(): int
    {
        $perVisitor = $this->between($this->from, $this->to)
            ->select('visitor_key')
            ->groupBy('visitor_key')
            ->havingRaw('count(distinct occurred_at::date) > 1');

        return EngagementEvent::query()->getConnection()->query()->fromSub($perVisitor, 'repeats')->count();
    }

    /** @return array<int, array{label: string, users: int, guests: int}> */
    public function timeline(): array
    {
        $rows = $this->between($this->from, $this->to)
            ->selectRaw("date_trunc('{$this->bucket}', occurred_at) as bucket,
                count(*) filter (where not is_guest) as users,
                count(*) filter (where is_guest) as guests")
            ->groupByRaw('1')
            ->get()
            ->keyBy(fn ($row) => CarbonImmutable::parse($row->bucket)->format('Y-m-d H'));

        $points = [];
        for ($at = $this->from; $at <= $this->to; $at = $this->bucket === 'hour' ? $at->addHour() : $at->addDay()) {
            $row = $rows->get($at->format('Y-m-d H'));
            $points[] = [
                'label'  => $at->format($this->bucket === 'hour' ? 'D H:00' : 'j M'),
                'users'  => (int) ($row->users ?? 0),
                'guests' => (int) ($row->guests ?? 0),
            ];
        }

        return $points;
    }

    /** @return array<int, object> */
    public function operations(string $sort = 'popular', int $limit = 10): array
    {
        $query = $this->between($this->from, $this->to)
            ->selectRaw('name, type, channel,
                count(*) as calls,
                count(distinct visitor_key) as visitors,
                count(*) filter (where not success) as errors,
                round(avg(duration_ms)) as avg_ms,
                round(percentile_cont(0.95) within group (order by duration_ms)) as p95_ms')
            ->groupBy('name', 'type', 'channel')
            ->limit($limit);

        match ($sort) {
            'rare'    => $query->orderBy('calls')->orderBy('name'),
            'slow'    => $query->havingRaw('count(*) >= 5')->orderByDesc('p95_ms'),
            'failing' => $query->havingRaw('count(*) filter (where not success) > 0')->orderByDesc('errors'),
            default   => $query->orderByDesc('calls')->orderBy('name'),
        };

        return $query->get()->all();
    }

    /**
     * Schema operations that nobody called in the period. Null when not applicable.
     *
     * @return array<int, array{name: string, type: string}>|null
     */
    public function unusedOperations(): ?array
    {
        if ($this->kind === 'rest' || ! config('engagement.graphql.enabled')) {
            return null;
        }

        try {
            $schema = app(ASTBuilder::class)->documentAST();
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        $called = EngagementEvent::query()->toBase()
            ->where('channel', 'graphql')
            ->where('occurred_at', '>=', $this->format($this->from))
            ->distinct()
            ->get(['name', 'type'])
            ->mapWithKeys(fn ($row) => ["{$row->type}.{$row->name}" => true]);

        $unused = [];
        foreach (['query' => 'Query', 'mutation' => 'Mutation'] as $type => $rootType) {
            if (! in_array($this->kind, ['all', $type], true) || ! isset($schema->types[$rootType])) {
                continue;
            }

            foreach ($schema->types[$rootType]->fields as $field) {
                $name = $field->name->value;

                if (! isset($called["{$type}.{$name}"])) {
                    $unused[] = ['name' => $name, 'type' => $type];
                }
            }
        }

        return $unused;
    }

    /** @return array<int, object{label: string, calls: int, visitors: int}> */
    public function platforms(): array
    {
        return $this->between($this->from, $this->to)
            ->selectRaw("coalesce(platform, 'Unknown') as label, count(*) as calls, count(distinct visitor_key) as visitors")
            ->groupByRaw('1')
            ->orderByDesc('calls')
            ->limit(6)
            ->get()
            ->all();
    }

    /** @return array<int, array<int, int>> ISO weekday (1-7) => hour (0-23) => calls */
    public function heatmap(): array
    {
        $grid = array_fill(1, 7, array_fill(0, 24, 0));

        $rows = $this->between($this->from, $this->to)
            ->selectRaw('extract(isodow from occurred_at)::int as day, extract(hour from occurred_at)::int as hour, count(*) as calls')
            ->groupByRaw('1, 2')
            ->get();

        foreach ($rows as $row) {
            $grid[$row->day][$row->hour] = (int) $row->calls;
        }

        return $grid;
    }

    /** @return array<int, object> */
    public function topUsers(int $limit = 8): array
    {
        $rows = $this->between($this->from, $this->to)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, count(*) as calls, count(distinct name) as features, max(occurred_at) as last_seen')
            ->groupBy('user_id')
            ->orderByDesc('calls')
            ->limit($limit)
            ->get();

        $names = self::userNames($rows->pluck('user_id')->all());

        return $rows->each(fn ($row) => $row->label = $names[$row->user_id] ?? "User #{$row->user_id}")->all();
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int|string, string>
     */
    public static function userNames(array $ids): array
    {
        $model = config('engagement.users.model');

        if ($ids === [] || ! $model || ! class_exists($model)) {
            return [];
        }

        $instance = new $model();

        return $model::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereIn($instance->getKeyName(), $ids)
            ->get()
            ->mapWithKeys(fn ($user) => [
                $user->getKey() => (string) ($user->getAttribute(config('engagement.users.name_attribute')) ?: "User #{$user->getKey()}"),
            ])
            ->all();
    }

    private function between(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->filtered()->whereBetween('occurred_at', [$this->format($from), $this->format($to)]);
    }

    private function filtered(): Builder
    {
        return EngagementEvent::query()->toBase()
            ->when($this->kind === 'rest', fn (Builder $q) => $q->where('channel', 'rest'))
            ->when(in_array($this->kind, ['query', 'mutation'], true), fn (Builder $q) => $q->where('type', $this->kind))
            ->when($this->audience === 'users', fn (Builder $q) => $q->where('is_guest', false))
            ->when($this->audience === 'guests', fn (Builder $q) => $q->where('is_guest', true));
    }

    private function format(CarbonImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }
}
