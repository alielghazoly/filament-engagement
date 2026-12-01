<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Uniparticle\FilamentEngagement\Models\AppEvent;

/**
 * Figures over app events (PostgreSQL). Every method respects the same filters.
 *
 * Unique counts are of visitors: a signed-in user counts once on all their devices,
 * a guest once per device.
 */
class EventReport
{
    public const METRICS = [
        'events', 'impressions', 'clicks', 'opens', 'unique_visitors', 'unique_users', 'unique_guests',
        'unique_viewers', 'unique_clickers', 'engaged_viewers', 'ctr', 'engagement_rate',
    ];

    /** breakdown dimension => grouping expression (community is a join) */
    private const DIMENSIONS = [
        'platform'     => "coalesce(e.platform, 'unknown')",
        'app_version'  => 'e.app_version',
        'name'         => 'e.name',
        'action'       => 'e.action',
        'section'      => 'e.section',
        'screen'       => 'e.screen_name',
        'content_type' => 'e.content_type',
        'campaign'     => 'e.campaign_id',
    ];

    private const USER_SORTS = ['last_event_at', 'first_event_at', 'events', 'clicks', 'user_id'];

    public function __construct(private ReportQuery $query) {}

    /** @return array<int, string> */
    public static function dimensions(): array
    {
        return array_merge(array_keys(self::DIMENSIONS), ['community']);
    }

    /** @return array<int, string> */
    public static function userSorts(): array
    {
        return self::USER_SORTS;
    }

    /** @return array<string, int|float|null> */
    public function totals(): array
    {
        return $this->metricsOf($this->grouped($this->events(), [])->first());
    }

    /**
     * One entry per period, including periods without events. Unique counts are per period,
     * so they do not add up to the totals.
     *
     * @param 'day'|'week'|'month' $interval
     * @return array<int, array<string, mixed>>
     */
    public function timeline(string $interval): array
    {
        $bucket = "to_char(date_trunc('{$interval}', e.occurred_at), 'YYYY-MM-DD')";
        $rows = $this->grouped($this->events(), ['period' => $bucket])->get()->keyBy('period');

        $at = match ($interval) {
            'week'  => $this->query->from->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $this->query->from->startOfMonth(),
            default => $this->query->from,
        };

        $points = [];

        while ($at <= $this->query->to) {
            $key = $at->toDateString();
            $points[] = ['period' => $key] + $this->metricsOf($rows->get($key));
            $at = match ($interval) {
                'week'  => $at->addWeek(),
                'month' => $at->addMonth(),
                default => $at->addDay(),
            };
        }

        return $points;
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: int}  [rows of the page, number of groups] */
    public function breakdown(string $by, string $sort, string $direction, int $page, int $perPage): array
    {
        $events = $this->events();

        if ($by === 'community') {
            $events->joinSub(ReportQuery::directory()->communityMemberships(), 'm', 'm.user_id', '=', 'e.user_id')
                ->whereIn('e.user_guard', config('engagement.guards'))
                ->when($this->query->filters['community'] ?? null, fn (Builder $q, array $ids) => $q->whereIn('m.community_id', $ids));
            $groups = ['key' => 'm.community_id', 'label' => 'm.community'];
        } else {
            $groups = ['key' => self::DIMENSIONS[$by]];
        }

        [$rows, $total] = $this->page($this->grouped($events, $groups), $sort, $direction, ['key'], $page, $perPage);

        return [
            array_map(fn (object $row) => ['key' => $row->key]
                + ($by === 'community' ? ['label' => $row->label] : [])
                + $this->metricsOf($row), $rows),
            $total,
        ];
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: int} */
    public function contents(string $sort, string $direction, int $page, int $perPage): array
    {
        $events = $this->events()->whereNotNull('e.content_type')->whereNotNull('e.content_id');
        $grouped = $this->grouped($events, ['content_type' => 'e.content_type', 'content_id' => 'e.content_id'], withDates: true);

        [$rows, $total] = $this->page($grouped, $sort, $direction, ['content_type', 'content_id'], $page, $perPage);

        return [
            array_map(fn (object $row) => ['content_type' => $row->content_type, 'content_id' => $row->content_id]
                + $this->metricsOf($row)
                + ['first_event_at' => $this->time($row->first_at), 'last_event_at' => $this->time($row->last_at)], $rows),
            $total,
        ];
    }

    /** @return array{first_event_at: ?string, last_event_at: ?string} */
    public function span(): array
    {
        $row = $this->events()->selectRaw('min(e.occurred_at) as first_at, max(e.occurred_at) as last_at')->first();

        return ['first_event_at' => $this->time($row->first_at), 'last_event_at' => $this->time($row->last_at)];
    }

    /**
     * Signed-in users with at least one matching event, one row each.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    public function users(string $sort, string $direction, int $page, int $perPage): array
    {
        $grouped = $this->userEventsQuery()
            ->selectRaw("e.user_id,
                count(*) as events,
                count(*) filter (where e.action = 'impression') as impressions,
                count(*) filter (where e.action = 'click') as clicks,
                count(*) filter (where e.action = 'open') as opens,
                min(e.occurred_at) as first_event_at,
                max(e.occurred_at) as last_event_at,
                string_agg(distinct coalesce(e.platform, 'unknown'), ',') as platforms")
            ->groupBy('e.user_id');

        [$rows, $total] = $this->page($grouped, $sort, $direction, ['user_id'], $page, $perPage);

        return [
            array_map(fn (object $row) => [
                'user_id'        => (int) $row->user_id,
                'events'         => (int) $row->events,
                'impressions'    => (int) $row->impressions,
                'clicks'         => (int) $row->clicks,
                'opens'          => (int) $row->opens,
                'platforms'      => explode(',', $row->platforms),
                'first_event_at' => $this->time($row->first_event_at),
                'last_event_at'  => $this->time($row->last_event_at),
            ], $rows),
            $total,
        ];
    }

    /**
     * Matching events of signed-in users, one row per event.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    public function userEvents(string $sort, string $direction, int $page, int $perPage): array
    {
        $total = $this->userEventsQuery()->count();

        $rows = $this->userEventsQuery()
            ->select([
                'e.id', 'e.event_id', 'e.user_id', 'e.name', 'e.action', 'e.section', 'e.screen_name', 'e.content_type',
                'e.content_id', 'e.campaign_id', 'e.platform', 'e.app_version', 'e.occurred_at',
            ])
            ->orderBy("e.{$sort}", $direction)
            ->orderBy('e.id', $direction)
            ->forPage($page, $perPage)
            ->get();

        return [
            $rows->map(fn (object $row) => [
                'event_id'     => $row->event_id,
                'user_id'      => (int) $row->user_id,
                'event_name'   => $row->name, // "name" is the user's, added by the API
                'action'       => $row->action,
                'section'      => $row->section,
                'screen_name'  => $row->screen_name,
                'content_type' => $row->content_type,
                'content_id'   => $row->content_id,
                'campaign_id'  => $row->campaign_id,
                'platform'     => $row->platform ?? 'unknown',
                'app_version'  => $row->app_version,
                'occurred_at'  => $this->time($row->occurred_at),
            ])->all(),
            $total,
        ];
    }

    private function userEventsQuery(): Builder
    {
        return $this->events()->whereNotNull('e.user_id')->whereIn('e.user_guard', config('engagement.guards'));
    }

    /** The events of the period that pass the filters. */
    private function events(): Builder
    {
        $query = $this->connection()->table((new AppEvent())->getTable(), 'e')
            ->where('e.occurred_at', '>=', $this->query->from->format('Y-m-d 00:00:00'))
            ->where('e.occurred_at', '<', $this->query->to->addDay()->format('Y-m-d 00:00:00'));

        foreach (ReportQuery::COLUMN_FILTERS as $filter => [$column]) {
            $values = $this->query->filters[$filter] ?? null;

            if ($values === null) {
                continue;
            }

            $query->where(function (Builder $q) use ($filter, $column, $values) {
                $q->whereIn("e.{$column}", $values);

                // events implied by a backend call may not say which platform made it
                if ($filter === 'platform' && in_array('unknown', $values, true)) {
                    $q->orWhereNull('e.platform');
                }
            });
        }

        if ($this->query->audience !== 'all') {
            $query->where('e.is_guest', $this->query->audience === 'guests');
        }

        $userIds = $this->query->filters['user_id'] ?? null;
        $communities = $this->query->filters['community'] ?? [];
        $units = $this->query->filters['unit'] ?? [];

        // ids of another guard are different people
        if ($userIds !== null || $communities !== [] || $units !== []) {
            $query->whereIn('e.user_guard', config('engagement.guards'));
        }

        if ($userIds !== null) {
            $query->whereIn('e.user_id', $userIds);
        }

        if ($communities !== [] || $units !== []) {
            $query->whereIn('e.user_id', ReportQuery::directory()->usersIn($communities, $units));
        }

        return $query;
    }

    /**
     * Metrics per group. Events are first summed per visitor, so that "viewed and then engaged"
     * can be answered for each of them.
     *
     * @param array<string, string> $groups  result column => SQL expression
     */
    private function grouped(Builder $events, array $groups, bool $withDates = false): Builder
    {
        $actions = array_values((array) config('engagement.reports.engagement_actions'));
        $marks = implode(', ', array_fill(0, count($actions), '?'));

        foreach ($groups as $alias => $expression) {
            $events->selectRaw("{$expression} as \"{$alias}\"")->groupByRaw($expression);
        }

        $events->selectRaw("e.visitor_key, e.is_guest,
                count(*) as events,
                count(*) filter (where e.action = 'impression') as impressions,
                count(*) filter (where e.action = 'click') as clicks,
                count(*) filter (where e.action = 'open') as opens,
                count(*) filter (where e.action in ({$marks})) as interactions,
                min(e.occurred_at) as first_at,
                max(e.occurred_at) as last_at", $actions)
            ->groupBy('e.visitor_key', 'e.is_guest');

        $outer = $this->connection()->query()->fromSub($events, 'v');

        foreach (array_keys($groups) as $alias) {
            $outer->addSelect("v.{$alias}")->groupBy("v.{$alias}");
        }

        $outer->selectRaw('coalesce(sum(events), 0) as events,
            coalesce(sum(impressions), 0) as impressions,
            coalesce(sum(clicks), 0) as clicks,
            coalesce(sum(opens), 0) as opens,
            count(*) as unique_visitors,
            count(*) filter (where not is_guest) as unique_users,
            count(*) filter (where is_guest) as unique_guests,
            count(*) filter (where impressions > 0) as unique_viewers,
            count(*) filter (where clicks > 0) as unique_clickers,
            count(*) filter (where impressions > 0 and interactions > 0) as engaged_viewers,
            round(100.0 * sum(clicks) / nullif(sum(impressions), 0), 2) as ctr,
            round(100.0 * count(*) filter (where impressions > 0 and interactions > 0)
                / nullif(count(*) filter (where impressions > 0), 0), 2) as engagement_rate');

        if ($withDates) {
            $outer->selectRaw('min(first_at) as first_at, max(last_at) as last_at');
        }

        return $outer;
    }

    /**
     * @param array<int, string> $tieBreakers  columns that make the order stable across pages
     * @return array{0: array<int, object>, 1: int}
     */
    private function page(Builder $grouped, string $sort, string $direction, array $tieBreakers, int $page, int $perPage): array
    {
        $total = $this->connection()->query()->fromSub(clone $grouped, 'g')->count();

        // $sort and $direction come from fixed lists checked by the caller
        $grouped->orderByRaw("\"{$sort}\" {$direction} nulls last");

        foreach (array_diff($tieBreakers, [$sort]) as $column) {
            $grouped->orderByRaw("\"{$column}\" asc");
        }

        return [$grouped->forPage($page, $perPage)->get()->all(), $total];
    }

    /** @return array<string, int|float|null> */
    private function metricsOf(?object $row): array
    {
        $metrics = [];

        foreach (self::METRICS as $metric) {
            $value = $row->{$metric} ?? null;
            $metrics[$metric] = in_array($metric, ['ctr', 'engagement_rate'], true)
                ? ($value === null ? null : (float) $value)
                : (int) $value;
        }

        return $metrics;
    }

    /** Stored times are in the application's time zone. */
    private function time(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, config('app.timezone'))->toIso8601String();
    }

    private function connection(): Connection
    {
        return DB::connection(config('engagement.connection'));
    }
}
