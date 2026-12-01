<?php

namespace Uniparticle\FilamentEngagement\Push;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Call this from your push code with what the push service answered. It never throws. */
class Deliveries
{
    /**
     * @param array<int, array{user_id?: int|null, platform?: string|null, accepted: bool, error?: string|null, broadcast?: bool}> $results
     */
    public static function record(string $notificationId, array $results): void
    {
        try {
            $now = now();

            $rows = array_map(fn (array $result) => [
                'notification_id' => Str::limit(strtolower($notificationId), 64, ''),
                'user_id'         => $result['user_id'] ?? null,
                'platform'        => $result['platform'] ?? null,
                'is_broadcast'    => $result['broadcast'] ?? false,
                'accepted'        => $result['accepted'],
                'error'           => isset($result['error']) ? Str::limit((string) $result['error'], 64, '') : null,
                'sent_at'         => $now,
            ], array_values($results));

            $connection = DB::connection(config('engagement.connection'));

            // inside a caller's transaction, a failed insert must not spoil it
            foreach (array_chunk($rows, 500) as $chunk) {
                $connection->transaction(fn () => $connection->table(config('engagement.push.deliveries_table'))->insert($chunk));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
