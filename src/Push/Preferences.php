<?php

namespace Uniparticle\FilamentEngagement\Push;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What a user allows: marketing pushes, and whether their device shows notifications at all. */
class Preferences
{
    /** @return array{marketing: bool, device_permission: bool|null} */
    public function get(int $userId): array
    {
        $row = $this->table()->where('user_id', $userId)->first();

        return [
            'marketing'         => $row === null ? true : (bool) $row->marketing,
            'device_permission' => $row?->device_permission === null ? null : (bool) $row->device_permission,
        ];
    }

    /** @param array{marketing?: bool, device_permission?: bool|null} $changes */
    public function set(int $userId, array $changes): array
    {
        $values = array_merge($this->get($userId), $changes);

        $this->table()->upsert(
            [['user_id' => $userId, 'updated_at' => now()] + $values],
            ['user_id'],
            ['marketing', 'device_permission', 'updated_at'],
        );

        return $values;
    }

    /** Selects the user_id of users who turned marketing pushes off. */
    public function optedOut(): Builder
    {
        return $this->table()->select('user_id')->where('marketing', false);
    }

    /** Selects the user_id of users whose app reported that notifications are blocked on the device. */
    public function blockedOnDevice(): Builder
    {
        return $this->table()->select('user_id')->where('device_permission', false);
    }

    private function table(): Builder
    {
        return DB::connection(config('engagement.connection'))->table(config('engagement.push.preferences_table'));
    }
}
