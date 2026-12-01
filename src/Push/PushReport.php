<?php

namespace Uniparticle\FilamentEngagement\Push;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Models\Campaign;

/**
 * What happened to pushes.
 *
 * "accepted" is the push service taking the message; it is not delivery. "received", "opened" and
 * "clicked" are what the apps reported. The list inside the app is counted separately.
 */
class PushReport
{
    /** app event section => action => result field */
    private const EVENTS = [
        'push'                 => ['received' => 'received', 'open' => 'opened', 'click' => 'clicked'],
        'in_app_notifications' => ['open' => 'in_app_opened', 'click' => 'in_app_clicked'],
    ];

    public function __construct(private Campaigns $campaigns) {}

    /** Selects the ids of notifications pushed in a period. */
    public function sentBetween(string $from, string $before): Builder
    {
        return $this->deliveries()->select('notification_id')
            ->where('sent_at', '>=', $from)
            ->where('sent_at', '<', $before)
            ->groupBy('notification_id');
    }

    /**
     * Figures for a set of notifications taken together.
     *
     * @param Builder|array<int, string> $notifications
     * @return array<string, mixed>
     */
    public function totals(Builder|array $notifications, ?string $platform = null): array
    {
        $sent = $this->sent($notifications, $platform)->first();
        $events = $this->events($notifications, $platform)->get();

        return $this->figures($sent, $events);
    }

    /**
     * @param Builder|array<int, string> $notifications
     * @return array<int, array<string, mixed>>
     */
    public function byPlatform(Builder|array $notifications, ?string $platform = null): array
    {
        $sent = $this->sent($notifications, $platform)->addSelect('platform')->groupBy('platform')->get()->keyBy('platform');
        $events = $this->events($notifications, $platform)->addSelect('platform')->groupBy('platform')->get()->groupBy('platform');

        return $sent->keys()->merge($events->keys())->unique()->sort()->values()
            ->map(fn ($name) => ['platform' => $name === '' ? null : $name]
                + $this->figures($sent->get($name), $events->get($name, collect())))
            ->all();
    }

    /**
     * One row per notification, with its title and campaign.
     *
     * @param array<int, string> $ids
     * @return array<int, array<string, mixed>>  in the order of the ids
     */
    public function each(array $ids, ?string $platform = null): array
    {
        if ($ids === []) {
            return [];
        }

        $sent = $this->sent($ids, $platform)
            ->addSelect('notification_id')
            ->selectRaw('min(sent_at) as first_sent_at')
            ->groupBy('notification_id')->get()->keyBy('notification_id');
        $events = $this->events($ids, $platform)->addSelect('content_id')->groupBy('content_id')->get()->groupBy('content_id');
        $known = $this->campaigns->channel()?->notifications($ids) ?? [];
        $campaigns = Campaign::query()->whereIn('notification_id', $ids)->pluck('code', 'notification_id');

        return array_map(function (string $id) use ($sent, $events, $known, $campaigns) {
            $notification = $known[$id] ?? null;
            $figures = $this->figures($sent->get($id), $events->get($id, collect()));
            $figures['in_app'] = [
                'listed' => $notification['in_app'] ?? 0,
                'read'   => $notification['in_app_read'] ?? 0,
            ] + $figures['in_app'];
            $first = $sent->get($id)?->first_sent_at;

            return [
                'notification_id' => $id,
                'campaign_id'     => $campaigns[$id] ?? null,
                'title'           => $notification['title'] ?? null,
                'first_sent_at'   => $first === null ? null : CarbonImmutable::parse($first, config('app.timezone'))->toIso8601String(),
            ] + $figures;
        }, array_values($ids));
    }

    /** @param Builder|array<int, string> $notifications */
    private function sent(Builder|array $notifications, ?string $platform): Builder
    {
        return $this->deliveries()
            ->whereIn('notification_id', $notifications)
            ->when($platform, fn (Builder $q) => $q->where('platform', $platform))
            ->selectRaw('count(*) filter (where not is_broadcast) as devices,
                count(*) filter (where accepted and not is_broadcast) as accepted,
                count(*) filter (where not accepted and not is_broadcast) as failed,
                count(distinct user_id) filter (where accepted) as users_reached,
                count(*) filter (where is_broadcast) as broadcasts,
                count(*) filter (where is_broadcast and accepted) as broadcasts_accepted');
    }

    /** @param Builder|array<int, string> $notifications */
    private function events(Builder|array $notifications, ?string $platform): Builder
    {
        return DB::connection(config('engagement.connection'))->table((new AppEvent())->getTable())
            ->where('content_type', 'notification')
            ->whereIn('content_id', $notifications)
            ->whereIn('section', array_keys(self::EVENTS))
            ->when($platform, fn (Builder $q) => $q->where('platform', $platform))
            ->select('section', 'action')
            ->selectRaw('count(*) as times, count(distinct visitor_key) as people')
            ->groupBy('section', 'action');
    }

    /** @return array<string, mixed> */
    private function figures(?object $sent, iterable $events): array
    {
        $none = ['times' => 0, 'users' => 0];
        $found = array_fill_keys(array_merge(...array_values(array_map('array_values', self::EVENTS))), $none);

        foreach ($events as $event) {
            $field = self::EVENTS[$event->section][$event->action] ?? null;

            if ($field !== null) {
                $found[$field] = ['times' => (int) $event->times, 'users' => (int) $event->people];
            }
        }

        $reached = (int) ($sent->users_reached ?? 0);
        // with a broadcast the number of people reached is unknown, so there is no rate
        $broadcasts = (int) ($sent->broadcasts ?? 0);
        $rate = fn (int $people) => $reached > 0 && $broadcasts === 0 ? round($people / $reached * 100, 2) : null;

        return [
            'sent' => [
                'devices'             => (int) ($sent->devices ?? 0),
                'accepted'            => (int) ($sent->accepted ?? 0),
                'failed'              => (int) ($sent->failed ?? 0),
                'users_reached'       => $reached,
                'broadcasts'          => $broadcasts,
                'broadcasts_accepted' => (int) ($sent->broadcasts_accepted ?? 0),
            ],
            'received'   => $found['received'],
            'opened'     => $found['opened'],
            'clicked'    => $found['clicked'],
            'open_rate'  => $rate($found['opened']['users']),
            'click_rate' => $rate($found['clicked']['users']),
            'in_app'     => ['opened' => $found['in_app_opened'], 'clicked' => $found['in_app_clicked']],
        ];
    }

    /**
     * Why devices were refused.
     *
     * @param Builder|array<int, string> $notifications
     * @return array<int, array{error: string|null, devices: int}>
     */
    public function failures(Builder|array $notifications, ?string $platform = null): array
    {
        return $this->deliveries()
            ->whereIn('notification_id', $notifications)
            ->when($platform, fn (Builder $q) => $q->where('platform', $platform))
            ->where('accepted', false)
            ->select('error')
            ->selectRaw('count(*) as devices')
            ->groupBy('error')
            ->orderByDesc('devices')
            ->limit(20)
            ->get()
            ->map(fn (object $row) => ['error' => $row->error, 'devices' => (int) $row->devices])
            ->all();
    }

    private function deliveries(): Builder
    {
        return DB::connection(config('engagement.connection'))->table(config('engagement.push.deliveries_table'));
    }
}
