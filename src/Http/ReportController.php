<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Uniparticle\FilamentEngagement\Reports\ContentTitles;
use Uniparticle\FilamentEngagement\Reports\EventReport;
use Uniparticle\FilamentEngagement\Reports\ReportQuery;
use Uniparticle\FilamentEngagement\Tracking\ContentOpens;

/** The reporting API: read only, for holders of an API key. */
class ReportController
{
    use Responds;

    private const INTERVALS = ['day', 'week', 'month'];

    private const DIRECTIONS = ['desc', 'asc'];

    private const MAX_PAGE = 100000;

    /** The values a dashboard can offer in its filters. */
    public function options(Request $request): JsonResponse
    {
        if ($request->query() !== []) {
            return $this->invalid(array_map(fn () => ['Unknown parameter.'], $request->query()));
        }

        $catalog = collect((array) config('engagement.catalog'));
        // "content_opened" is recorded from backend calls, so it exists only with the usage log
        $tracked = collect(config('engagement.usage.enabled') ? (array) config('engagement.track') : []);

        return $this->ok([
            'names'       => config('engagement.usage.enabled') ? $catalog->keys()->push(ContentOpens::NAME)->values() : $catalog->keys()->values(),
            'actions'     => $catalog->pluck('action')->push('open')->unique()->sort()->values(),
            'sections'    => $catalog->pluck('section')->merge($tracked->pluck('section'))->filter()->unique()->sort()->values(),
            'platforms'   => array_merge((array) config('engagement.app_events.platforms'), ['unknown']),
            'dimensions'  => EventReport::dimensions(),
            'communities' => ReportQuery::directoryProblem() === null ? ReportQuery::directory()->communities() : [],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return $this->report($request, [], fn (EventReport $report) => ['data' => $report->totals()]);
    }

    public function timeseries(Request $request): JsonResponse
    {
        return $this->report($request, ['interval' => [self::INTERVALS, 'day']], fn (EventReport $report, ReportQuery $query) => [
            'data' => $report->timeline($query->options['interval']),
        ]);
    }

    public function breakdown(Request $request): JsonResponse
    {
        $options = ['by' => [EventReport::dimensions(), 'platform']] + $this->paging(array_merge(EventReport::METRICS, ['key']), 'events');

        // grouping by community has the same needs as filtering by it
        if ($request->query('by') === 'community' && ($problem = ReportQuery::directoryProblem()) !== null) {
            return $this->invalid(['by' => [$problem]]);
        }

        return $this->report($request, $options, function (EventReport $report, ReportQuery $query) {
            [$rows, $total] = $report->breakdown($query->options['by'], ...$this->pageArguments($query));

            return ['data' => $rows, 'pagination' => $this->pagination($query, $total)];
        });
    }

    public function contents(Request $request, ContentTitles $titles): JsonResponse
    {
        $options = $this->paging(array_merge(EventReport::METRICS, ['content_id']), 'events');

        return $this->report($request, $options, function (EventReport $report, ReportQuery $query) use ($titles) {
            [$rows, $total] = $report->contents(...$this->pageArguments($query));

            return ['data' => $titles->add($rows), 'pagination' => $this->pagination($query, $total)];
        });
    }

    public function content(Request $request, ContentTitles $titles, string $type, string $id): JsonResponse
    {
        $input = $request->query();

        // the content comes from the path; it cannot be filtered a second time
        foreach (['content_type', 'content_id'] as $field) {
            if (array_key_exists($field, $input)) {
                return $this->invalid([$field => ['Given by the path.']]);
            }
        }

        $input = ['content_type' => $type, 'content_id' => $id] + $input;

        return $this->report($request, ['interval' => [self::INTERVALS, 'day']], function (EventReport $report, ReportQuery $query) use ($titles, $type, $id) {
            [$platforms] = $report->breakdown('platform', 'events', 'desc', 1, 20);

            return ['data' => $titles->add([['content_type' => $type, 'content_id' => $id]])[0] + [
                'totals'     => $report->totals(),
            ] + $report->span() + [
                'platforms'  => $platforms,
                'timeseries' => $report->timeline($query->options['interval']),
            ]];
        }, $input);
    }

    public function users(Request $request): JsonResponse
    {
        return $this->userList($request, 'users', EventReport::userSorts(), 'last_event_at');
    }

    public function userEvents(Request $request): JsonResponse
    {
        return $this->userList($request, 'userEvents', ['occurred_at', 'user_id'], 'occurred_at');
    }

    /** @param array<int, string> $sorts */
    private function userList(Request $request, string $method, array $sorts, string $default): JsonResponse
    {
        return $this->report($request, $this->paging($sorts, $default), function (EventReport $report, ReportQuery $query) use ($request, $method) {
            [$rows, $total] = $report->{$method}(...$this->pageArguments($query));

            $directory = ReportQuery::directoryProblem() === null ? ReportQuery::directory() : null;
            $profiles = $directory?->profiles(array_values(array_unique(array_column($rows, 'user_id')))) ?? [];

            $rows = array_map(function (array $row) use ($profiles) {
                $profile = $profiles[$row['user_id']] ?? ['name' => null, 'units' => []];

                return ['user_id' => $row['user_id'], 'name' => $profile['name'], 'units' => $profile['units']] + $row;
            }, $rows);

            $key = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

            // a trail of who read personal data
            Log::info('Analytics user data accessed', [
                'api_key_id' => $key->id,
                'api_key'    => $key->name,
                'report'     => $method,
                'query'      => $query->describe(),
                'page'       => $query->options['page'],
                'returned'   => count($rows),
                'ip'         => $request->ip(),
            ]);

            return ['data' => $rows, 'pagination' => $this->pagination($query, $total)];
        });
    }

    /**
     * @param array<string, array{0: array<int, string>|int, 1: string|int}> $options
     * @param callable(EventReport, ReportQuery): array<string, mixed> $build
     * @param array<string, mixed>|null $input
     */
    private function report(Request $request, array $options, callable $build, ?array $input = null): JsonResponse
    {
        $query = ReportQuery::parse($input ?? $request->query(), $options);

        if (is_array($query)) {
            return $this->invalid($query);
        }

        $result = $build(new EventReport($query), $query);

        return $this->ok($result['data'], ['query' => $query->describe()]
            + (isset($result['pagination']) ? ['pagination' => $result['pagination']] : []));
    }

    /**
     * @param array<int, string> $sorts
     * @return array<string, array{0: array<int, string>|int, 1: string|int}>
     */
    private function paging(array $sorts, string $default): array
    {
        return [
            'sort'      => [$sorts, $default],
            'direction' => [self::DIRECTIONS, 'desc'],
            'page'      => [self::MAX_PAGE, 1],
            'per_page'  => [(int) config('engagement.reports.max_per_page'), 25],
        ];
    }

    /** @return array{0: string, 1: string, 2: int, 3: int} */
    private function pageArguments(ReportQuery $query): array
    {
        return [$query->options['sort'], $query->options['direction'], $query->options['page'], $query->options['per_page']];
    }

    /** @return array<string, int> */
    private function pagination(ReportQuery $query, int $total): array
    {
        return [
            'page'      => $query->options['page'],
            'per_page'  => $query->options['per_page'],
            'total'     => $total,
            'last_page' => max(1, (int) ceil($total / $query->options['per_page'])),
        ];
    }
}
