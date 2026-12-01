<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Uniparticle\FilamentEngagement\Models\AppEvent;

/** The dashboard queries over the events the apps send (PostgreSQL). */
class EventsOverview
{
    /** key => [label, hours, bucket] */
    public const PERIODS = UsageReport::PERIODS;

    public const AUDIENCES = UsageReport::AUDIENCES;

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly string $bucket;

    private int $hours;

    public function __construct(
        string $period = '7d',
        private string $platform = 'all',
        private string $audience = 'all',
    ) {
        [, $this->hours, $this->bucket] = self::PERIODS[$period] ?? self::PERIODS['7d'];

        $this->to = CarbonImmutable::now();
        // start on a bucket boundary so the first point of the chart is complete
        $this->from = $this->bucket === 'hour'
            ? $this->to->subHours($this->hours - 1)->startOfHour()
            : $this->to->subDays(intdiv($this->hours, 24) - 1)->startOfDay();
    }

    /** @return array<string, string> */
    public static function platforms(): array
    {
        $labels = ['ios' => 'iOS', 'android' => 'Android'];

        return ['all' => 'All platforms'] + collect((array) config('engagement.app_events.platforms'))
            ->mapWithKeys(fn (string $platform) => [$platform => $labels[$platform] ?? ucfirst($platform)])
            ->all();
    }

    /** @return array<string, array{value: float|int|null, previous: float|int|null, change: float|null}> */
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
                'change'   => $value !== null && $before > 0 ? round(($value - $before) / $before * 100, 1) : null,
            ];
        }

        return $summary;
    }

    /** @return array<string, float|int|null> */
    private function totals(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->between($from, $to)->selectRaw(
            "count(*) as events,
             count(distinct visitor_key) as visitors,
             count(distinct visitor_key) filter (where not is_guest) as users,
             count(distinct visitor_key) filter (where is_guest) as guests,
             count(*) filter (where action = 'impression') as impressions,
             count(*) filter (where action = 'click') as clicks"
        )->first();

        return [
            'events'      => (int) $row->events,
            'visitors'    => (int) $row->visitors,
            'users'       => (int) $row->users,
            'guests'      => (int) $row->guests,
            'impressions' => (int) $row->impressions,
            'clicks'      => (int) $row->clicks,
            'ctr'         => $row->impressions > 0 ? round($row->clicks / $row->impressions * 100, 2) : null,
        ];
    }

    /**
     * Daily / weekly / monthly active signed-in users (users who sent an event), independent of the selected period.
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

    /** Visitors in the period who sent events on two or more different days. */
    public function repeatVisitors(): int
    {
        $perVisitor = $this->between($this->from, $this->to)
            ->select('visitor_key')
            ->groupBy('visitor_key')
            ->havingRaw('count(distinct occurred_at::date) > 1');

        return AppEvent::query()->getConnection()->query()->fromSub($perVisitor, 'repeats')->count();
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

    /** @return array<int, object{name: string, section: ?string, events: int, visitors: int}> */
    public function names(string $sort = 'popular', int $limit = 10): array
    {
        $query = $this->between($this->from, $this->to)
            ->selectRaw('name, max(section) as section, count(*) as events, count(distinct visitor_key) as visitors')
            ->groupBy('name')
            ->limit($limit);

        $sort === 'rare'
            ? $query->orderBy('events')->orderBy('name')
            : $query->orderByDesc('events')->orderBy('name');

        return $query->get()->all();
    }

    /**
     * Events in the catalog that no app sent in the period. Tells what the apps do not report yet.
     *
     * @return array<int, array{name: string, section: ?string}>
     */
    public function silentEvents(): array
    {
        $sent = $this->between($this->from, $this->to)->distinct()->pluck('name')->flip();

        $silent = [];
        foreach ((array) config('engagement.catalog') as $name => $definition) {
            if (! isset($sent[$name])) {
                $silent[] = ['name' => $name, 'section' => $definition['section'] ?? null];
            }
        }

        return $silent;
    }

    /** @return array<int, array<string, mixed>> the items people interacted with most */
    public function content(int $limit = 8): array
    {
        $rows = $this->between($this->from, $this->to)
            ->whereNotNull('content_id')
            ->selectRaw("content_type, content_id, count(*) as events,
                count(*) filter (where action = 'impression') as impressions,
                count(*) filter (where action = 'click') as clicks,
                count(distinct visitor_key) as visitors")
            ->groupBy('content_type', 'content_id')
            ->orderByDesc('events')
            ->orderBy('content_type')
            ->orderBy('content_id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'content_type' => (string) $row->content_type,
                'content_id'   => (string) $row->content_id,
                'events'       => (int) $row->events,
                'impressions'  => (int) $row->impressions,
                'clicks'       => (int) $row->clicks,
                'visitors'     => (int) $row->visitors,
                'ctr'          => $row->impressions > 0 ? round($row->clicks / $row->impressions * 100, 1) : null,
            ])
            ->all();

        return app(ContentTitles::class)->add($rows);
    }

    /** @return array<int, object> events by area of the app */
    public function sections(): array
    {
        return $this->between($this->from, $this->to)
            ->selectRaw("coalesce(section, 'other') as label, count(*) as events, count(distinct visitor_key) as visitors,
                count(*) filter (where action = 'impression') as impressions,
                count(*) filter (where action = 'click') as clicks")
            ->groupByRaw('1')
            ->orderByDesc('events')
            ->limit(10)
            ->get()
            ->each(fn ($row) => $row->ctr = $row->impressions > 0 ? round($row->clicks / $row->impressions * 100, 1) : null)
            ->all();
    }

    /** @return array<int, object{label: string, events: int, visitors: int}> */
    public function versions(): array
    {
        return $this->between($this->from, $this->to)
            ->selectRaw("coalesce(platform, 'Unknown') || coalesce(' ' || app_version, '') as label,
                count(*) as events, count(distinct visitor_key) as visitors")
            ->groupByRaw('1')
            ->orderByDesc('events')
            ->limit(8)
            ->get()
            ->all();
    }

    /** @return array<int, array<int, int>> ISO weekday (1-7) => hour (0-23) => events */
    public function heatmap(): array
    {
        $grid = array_fill(1, 7, array_fill(0, 24, 0));

        $rows = $this->between($this->from, $this->to)
            ->selectRaw('extract(isodow from occurred_at)::int as day, extract(hour from occurred_at)::int as hour, count(*) as events')
            ->groupByRaw('1, 2')
            ->get();

        foreach ($rows as $row) {
            $grid[$row->day][$row->hour] = (int) $row->events;
        }

        return $grid;
    }

    /** @return array<int, object> */
    public function topUsers(int $limit = 8): array
    {
        $rows = $this->between($this->from, $this->to)
            ->whereNotNull('user_id')
            ->selectRaw('user_id, count(*) as events, count(distinct name) as kinds, max(occurred_at) as last_seen')
            ->groupBy('user_id')
            ->orderByDesc('events')
            ->orderBy('user_id')
            ->limit($limit)
            ->get();

        $names = UsageReport::userNames($rows->pluck('user_id')->all());

        return $rows->each(fn ($row) => $row->label = $names[$row->user_id] ?? "User #{$row->user_id}")->all();
    }

    private function between(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->filtered()->whereBetween('occurred_at', [$this->format($from), $this->format($to)]);
    }

    private function filtered(): Builder
    {
        return AppEvent::query()->toBase()
            ->when(isset(self::platforms()[$this->platform]) && $this->platform !== 'all', fn (Builder $q) => $q->where('platform', $this->platform))
            ->when($this->audience === 'users', fn (Builder $q) => $q->where('is_guest', false))
            ->when($this->audience === 'guests', fn (Builder $q) => $q->where('is_guest', true));
    }

    private function format(CarbonImmutable $moment): string
    {
        return $moment->format('Y-m-d H:i:s');
    }
}
