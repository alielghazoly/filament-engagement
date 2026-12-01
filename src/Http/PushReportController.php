<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Uniparticle\FilamentEngagement\Models\Campaign;
use Uniparticle\FilamentEngagement\Push\PushReport;
use Uniparticle\FilamentEngagement\Reports\ReportQuery;

/** Push results over a period: totals, per platform and per notification. */
class PushReportController
{
    use Paginates;
    use Responds;

    private const UUID = '/^[0-9a-fA-F\-]{8,64}$/D';

    public function __invoke(Request $request, PushReport $report): JsonResponse
    {
        $lists = ['campaign_id', 'notification_id'];
        [$values, $errors] = $this->parameters($request, [
            'from'            => [],
            'to'              => [],
            'platform'        => ['nullable', 'in:' . implode(',', (array) config('engagement.app_events.platforms'))],
            'campaign_id'     => [],
            'notification_id' => [],
        ]);

        [$from, $to] = ReportQuery::period($request->query(), $errors);
        $chosen = [];

        foreach ($lists as $name) {
            $chosen[$name] = ReportQuery::values(
                $request->query($name),
                $name,
                $name === 'campaign_id' ? '/^[A-Za-z0-9._\-]{1,64}$/D' : self::UUID,
                $errors,
            );
        }

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $notifications = $report->sentBetween(
            $from->format('Y-m-d 00:00:00'),
            $to->addDay()->format('Y-m-d 00:00:00'),
        );

        if ($chosen['notification_id'] !== []) {
            $notifications->whereIn('notification_id', array_map('strtolower', $chosen['notification_id']));
        }

        if ($chosen['campaign_id'] !== []) {
            $notifications->whereIn('notification_id', Campaign::query()
                ->select('notification_id')
                ->whereIn('code', $chosen['campaign_id'])
                ->whereNotNull('notification_id')
                ->toBase());
        }

        $platform = $values['platform'] ?? null;

        if ($platform !== null) {
            $notifications->where('platform', $platform);
        }

        $total = $notifications->getCountForPagination(['notification_id']);
        $page = (clone $notifications)
            ->orderByRaw('min(sent_at) desc')
            ->orderBy('notification_id')
            ->forPage((int) $values['page'], (int) $values['per_page'])
            ->pluck('notification_id')
            ->all();

        return $this->ok(
            [
                'totals'        => ['notifications' => $total] + $report->totals(clone $notifications, $platform),
                'by_platform'   => $report->byPlatform(clone $notifications, $platform),
                'failures'      => $report->failures(clone $notifications, $platform),
                'notifications' => $report->each($page, $platform),
            ],
            [
                'query' => [
                    'from'     => $from->toDateString(),
                    'to'       => $to->toDateString(),
                    'timezone' => config('app.timezone'),
                    'filters'  => (object) array_filter($chosen + ['platform' => $platform]),
                ],
                'pagination' => $this->pagination($values, $total),
            ],
        );
    }
}
