<?php

namespace Uniparticle\FilamentEngagement\Ingest;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns the content an app refers to into the content that is stored, so that the same
 * item always has the same type and id however the app knows it.
 */
class ContentResolver
{
    /**
     * @param array<int, array<string, mixed>> $events  clean events, keyed by their position in the batch
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, array<int, string>>>}  [events, errors]
     */
    public function resolve(array $events, int|string|null $userId): array
    {
        $types = (array) config('engagement.content_types');
        $errors = [];
        $own = $this->ownRows($events, $types, $userId);

        foreach ($events as $index => $event) {
            $type = $event['content_type'];
            $rule = $types[$type] ?? null;
            $id = $event['content_id'];

            if ($rule === null) {
                continue;
            }

            if ($id !== null && isset($rule['client_id'])) {
                if ($this->isNumber($id)) {
                    $id = $own[$type][(int) $id] ?? null;
                } elseif (($rule['client_id']['accept_uuid'] ?? false) && Str::isUuid($id)) {
                    $id = strtolower($id); // as stored, so reports can match it
                } else {
                    $id = null;
                }

                if ($id === null) {
                    $errors[$index] = ['content_id' => ["No such {$type} for this user."]];
                    unset($events[$index]);

                    continue;
                }
            }

            $events[$index]['content_id'] = $id === null ? null : (string) $id;
            $events[$index]['content_type'] = $rule['stored_as'] ?? $type;
        }

        return [$events, $errors];
    }

    /**
     * For types the app knows by a per-user row id: [type => [row id => item id]], own rows only.
     *
     * @param array<int, array<string, mixed>> $events
     * @param array<string, array<string, mixed>> $types
     * @return array<string, array<int, mixed>>
     */
    private function ownRows(array $events, array $types, int|string|null $userId): array
    {
        $wanted = [];

        foreach ($events as $event) {
            $type = $event['content_type'];

            if (isset($types[$type]['client_id']) && $event['content_id'] !== null && $this->isNumber($event['content_id'])) {
                $wanted[$type][] = (int) $event['content_id'];
            }
        }

        if ($userId === null) {
            return [];
        }

        $found = [];

        foreach ($wanted as $type => $ids) {
            $map = $types[$type]['client_id'];

            $found[$type] = DB::table($map['table'])
                ->whereIn('id', array_unique($ids))
                ->where($map['user'] ?? 'user_id', $userId) // never another user's row
                ->pluck($map['item'], 'id')
                ->all();
        }

        return $found;
    }

    private function isNumber(string $id): bool
    {
        return ctype_digit($id) && strlen($id) <= 18;
    }
}
