<?php

namespace Uniparticle\FilamentEngagement\Segments\Rules;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Uniparticle\FilamentEngagement\Contracts\SegmentRule;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Models\EngagementEvent;
use Uniparticle\FilamentEngagement\Segments\Window;

/**
 * Users who used the app at all. Exclude it to find inactive users.
 * Without the usage log, "used the app" means "sent an event", so apps that send none look inactive.
 */
class ActivityRule implements SegmentRule
{
    public function label(): string
    {
        return config('engagement.usage.enabled') ? 'Used the app' : 'Sent events from the app';
    }

    public function validation(): array
    {
        return Window::validation();
    }

    public function fields(): array
    {
        return Window::fields();
    }

    public function users(array $settings): Builder
    {
        $connection = DB::connection(config('engagement.connection'));

        $signedIn = fn (string $table) => Window::apply(
            $connection->table($table)
                ->select('user_id')
                ->whereNotNull('user_id')
                ->whereIn('user_guard', config('engagement.guards')),
            'occurred_at',
            $settings,
        );

        $events = $signedIn((new AppEvent())->getTable());

        // app events, and backend calls (kept for a shorter time)
        if (config('engagement.usage.enabled')) {
            $events->union($signedIn((new EngagementEvent())->getTable()));
        }

        return $connection->query()->fromSub($events, 'activity')->select('user_id');
    }
}
