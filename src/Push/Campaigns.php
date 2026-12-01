<?php

namespace Uniparticle\FilamentEngagement\Push;

use Illuminate\Database\QueryException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Uniparticle\FilamentEngagement\Contracts\PushChannel;
use Uniparticle\FilamentEngagement\Models\Campaign;
use Uniparticle\FilamentEngagement\Models\Segment;
use Uniparticle\FilamentEngagement\Segments\Segments;

/** Targeted pushes to saved segments. */
class Campaigns
{
    public const CODE = '/^[A-Za-z0-9._\-]{3,64}$/D';

    public function __construct(private Segments $segments, private Preferences $preferences) {}

    public function channel(): ?PushChannel
    {
        $class = config('engagement.push.channel');

        return $class ? app($class) : null;
    }

    /** The campaign a notification belongs to, for your push payload. */
    public static function codeFor(string $notificationId): ?string
    {
        return Campaign::query()->where('notification_id', strtolower($notificationId))->value('code');
    }

    /**
     * How many of the segment's users would receive a push, and why the others would not.
     *
     * @return array{selected: int, excluded: array<string, int>, eligible: int}
     */
    public function preview(Segment $segment): array
    {
        $this->segments->refresh($segment);

        return $this->counts($segment);
    }

    /**
     * The same figures for the members found at the last refresh.
     *
     * @return array{selected: int, excluded: array<string, int>, eligible: int}
     */
    public function counts(Segment $segment): array
    {
        return $this->audience($segment)[0];
    }

    /**
     * @param array<string, mixed> $message  already validated against the channel
     * @throws CampaignException
     */
    public function send(Segment $segment, string $code, string $name, array $message, string $by): Campaign
    {
        $channel = $this->channel() ?? throw new CampaignException('Push campaigns are not configured.');

        if (! preg_match(self::CODE, $code)) {
            throw new CampaignException('The campaign ID is 3 to 64 letters, digits, dots, dashes or underscores.', field: 'code');
        }

        // so that a retried request can never push twice
        $taken = fn () => new CampaignException('A campaign with this ID already exists.', CampaignException::DUPLICATE, 'code');

        if (Campaign::query()->where('code', $code)->exists()) {
            throw $taken();
        }

        $this->segments->refresh($segment);

        try {
            $campaign = DB::connection(config('engagement.connection'))->transaction(function () use ($segment, $code, $name, $message, $by, $channel) {
                // reserving the ID first makes a second, simultaneous request fail before it sends
                $campaign = Campaign::query()->create([
                    'code'               => $code,
                    'name'               => $name,
                    'segment_id'         => $segment->id,
                    'segment_name'       => $segment->name,
                    'segment_definition' => $segment->definition,
                    'message'            => $message,
                    'created_by'         => $by,
                ]);

                [$counts, $eligible] = $this->audience($segment);
                $max = (int) config('engagement.push.max_recipients');

                if ($counts['eligible'] === 0) {
                    throw new CampaignException('Nobody in this segment can receive the push.');
                }

                if ($counts['eligible'] > $max) {
                    throw new CampaignException('One campaign can reach at most ' . number_format($max) . ' users. Narrow the segment.');
                }

                $userIds = $eligible->orderBy('sm.user_id')->pluck('sm.user_id')->map(fn ($id) => (int) $id)->all();
                $notificationId = $channel->send($userIds, $message, $code);

                $campaign->update(['notification_id' => strtolower($notificationId), 'eligible' => count($userIds)]
                    + ['selected' => $counts['selected'], 'excluded' => $counts['excluded']]);

                return $campaign;
            });
        } catch (QueryException $e) {
            // 23505 = unique violation: someone else took the ID
            throw $e->getCode() === '23505' && Campaign::query()->where('code', $code)->exists() ? $taken() : $e;
        }

        Log::info('engagement campaign sent', [
            'campaign'   => $campaign->code,
            'segment_id' => $segment->id,
            'recipients' => $campaign->eligible,
            'by'         => $by,
        ]);

        return $campaign;
    }

    /** @return array{0: array{selected: int, excluded: array<string, int>, eligible: int}, 1: Builder} */
    private function audience(Segment $segment): array
    {
        $remaining = $this->segments->members($segment);
        $selected = (clone $remaining)->count();
        $channel = $this->channel();

        $reasons = ($channel?->exclusions($this->segments->members($segment)) ?? []) + [
            'turned_off_marketing'      => $this->preferences->optedOut(),
            'notifications_blocked'     => $this->preferences->blockedOnDevice(),
        ];

        $excluded = [];

        // each user is counted under the first reason that applies
        foreach ($reasons as $reason => $users) {
            $matching = DB::connection(config('engagement.connection'))->query()
                ->fromSub($users, 'excluded_users')
                ->select('excluded_users.user_id')
                ->whereNotNull('excluded_users.user_id');

            $excluded[$reason] = (clone $remaining)->whereIn('sm.user_id', $matching)->count();
            $remaining->whereNotIn('sm.user_id', $matching);
        }

        return [
            ['selected' => $selected, 'excluded' => $excluded, 'eligible' => (clone $remaining)->count()],
            $remaining,
        ];
    }
}
