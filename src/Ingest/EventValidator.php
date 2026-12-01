<?php

namespace Uniparticle\FilamentEngagement\Ingest;

use Carbon\Carbon;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks one event sent by an app against the catalog. Everything here is client input,
 * and one bad value must never make the database reject the rest of the batch.
 */
class EventValidator
{
    private const FIELDS = [
        'event_id', 'name', 'occurred_at', 'user_id', 'platform', 'app_version', 'screen_name', 'session_id',
        'content_type', 'content_id', 'campaign_id', 'properties',
    ];

    private const IDENTIFIER = '/^[A-Za-z0-9._:\-]{1,64}$/D';

    private const SLUG = '/^[a-z][a-z0-9_]{0,39}$/D';

    private const TIMESTAMP = '/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d{1,9})?(Z|[+\-]([01]\d|2[0-3]):?[0-5]\d)$/D';

    /**
     * @param array{platform: mixed, app_version: mixed} $defaults  values given once for the whole batch
     * @return array{0: array<string, mixed>, 1: array<string, array<int, string>>}  [clean values, errors by field]
     */
    public function check(mixed $event, array $defaults, int|string|null $userId): array
    {
        if (! is_array($event) || array_is_list($event)) {
            return [[], ['event' => ['Each event must be an object.']]];
        }

        $errors = [];
        $fail = function (string $field, string $message) use (&$errors): void {
            $errors[$field][] = $message;
        };

        foreach (array_diff(array_keys($event), self::FIELDS) as $unknown) {
            $fail(Str::limit((string) $unknown, 40, ''), 'Unknown field. Put extra values inside "properties".');
        }

        $id = $event['event_id'] ?? null;
        if (! is_string($id) || ! Str::isUuid($id)) {
            $fail('event_id', 'Required: a UUID generated once per event.');
        }

        $name = $event['name'] ?? null;
        $definition = is_string($name) ? (config('engagement.catalog')[$name] ?? null) : null;
        if ($definition === null) {
            $fail('name', 'Required: an event name from the catalog.');
        }

        $occurredAt = $this->timestamp($event['occurred_at'] ?? null, $fail);

        $platform = $event['platform'] ?? $defaults['platform'];
        $platform = is_string($platform) ? strtolower($platform) : null;
        if (! in_array($platform, config('engagement.app_events.platforms'), true)) {
            $fail('platform', 'Required: ' . implode(' or ', config('engagement.app_events.platforms')) . '.');
        }

        $version = $event['app_version'] ?? $defaults['app_version'];
        if (! is_string($version) || ! preg_match('/^[A-Za-z0-9._+\-]{1,32}$/D', $version)) {
            $fail('app_version', 'Required: up to 32 letters, digits, dots, plus or dashes.');
        }

        // the stored user always comes from the token; a mismatch means the event belongs to someone else
        if (isset($event['user_id'])) {
            if ($userId === null || ! is_scalar($event['user_id']) || (string) $event['user_id'] !== (string) $userId) {
                $fail('user_id', 'Does not match the signed-in user.');
            }
        }

        $identifiers = [];
        foreach (['content_id', 'campaign_id', 'session_id'] as $field) {
            $value = $event[$field] ?? null;
            $value = is_int($value) ? (string) $value : $value;

            if ($value !== null && (! is_string($value) || ! preg_match(self::IDENTIFIER, $value))) {
                $fail($field, 'Up to 64 letters, digits, dots, colons, underscores or dashes.');
                $value = null;
            }

            $identifiers[$field] = $value;
        }

        $screen = $event['screen_name'] ?? null;
        if ($screen !== null && ! $this->isText($screen, 100)) {
            $fail('screen_name', 'Plain text, up to 100 characters.');
        }

        $contentType = $event['content_type'] ?? null;
        if ($contentType !== null && (! is_string($contentType) || ! preg_match(self::SLUG, $contentType))) {
            $fail('content_type', 'Lower case letters, digits and underscores, up to 40.');
            $contentType = null;
        }

        if ($definition !== null) {
            $contentType = $this->content($definition, $contentType, $identifiers['content_id'], $fail);

            foreach ($definition['requires'] ?? [] as $field) {
                if (blank($event[$field] ?? null)) {
                    $fail($field, "Required for {$name}.");
                }
            }
        }

        $properties = $this->properties($event['properties'] ?? null, $fail);

        if ($errors !== []) {
            return [[], $errors];
        }

        return [[
            'event_id'     => strtolower($id),
            'name'         => $name,
            'action'       => $definition['action'],
            'section'      => $definition['section'] ?? null,
            'content_type' => $contentType,
            'content_id'   => $identifiers['content_id'],
            'campaign_id'  => $identifiers['campaign_id'],
            'session_id'   => $identifiers['session_id'],
            'screen_name'  => $screen,
            'platform'     => $platform,
            'app_version'  => $version,
            'properties'   => $properties,
            'occurred_at'  => $occurredAt,
        ], []];
    }

    /** @param array<string, mixed> $definition */
    private function content(array $definition, ?string $type, ?string $id, callable $fail): ?string
    {
        $allowed = $definition['content'] ?? null;

        if ($allowed === null) {
            if ($type !== null || $id !== null) {
                $fail('content_id', 'This event does not refer to content.');
            }

            return null;
        }

        if ($id === null) {
            if ($definition['required'] ?? false) {
                $fail('content_id', 'Required for this event.');
            }
        } elseif ($type === null) {
            if (is_array($allowed) && count($allowed) === 1) {
                return $allowed[0];
            }

            $fail('content_type', 'Required with content_id for this event.');
        }

        if ($type !== null && is_array($allowed) && ! in_array($type, $allowed, true)) {
            $fail('content_type', 'Must be one of: ' . implode(', ', $allowed) . '.');
        }

        return $type;
    }

    private function timestamp(mixed $value, callable $fail): ?string
    {
        if (is_string($value) && preg_match(self::TIMESTAMP, $value, $match) && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            try {
                $at = Carbon::parse($value)->setTimezone(config('app.timezone'));
            } catch (Throwable) {
                $at = null;
            }

            if ($at !== null) {
                if ($at->gt(now()->addMinutes((int) config('engagement.app_events.max_future_minutes')))) {
                    $fail('occurred_at', 'Is in the future. Check the device clock.');
                } elseif ($at->lt(now()->subDays((int) config('engagement.app_events.max_age_days')))) {
                    $fail('occurred_at', 'Is older than ' . config('engagement.app_events.max_age_days') . ' days.');
                }

                return $at->format('Y-m-d H:i:s');
            }
        }

        $fail('occurred_at', 'Required: ISO 8601 with a time zone, for example 2026-11-30T14:05:09Z.');

        return null;
    }

    /** @return array<string, mixed>|null */
    private function properties(mixed $properties, callable $fail): ?array
    {
        if ($properties === null || $properties === []) {
            return null;
        }

        $max = (int) config('engagement.app_events.max_properties');

        if (! is_array($properties) || array_is_list($properties) || count($properties) > $max) {
            $fail('properties', "An object with at most {$max} values.");

            return null;
        }

        foreach ($properties as $key => $value) {
            if (! preg_match(self::SLUG, (string) $key)) {
                $fail('properties', 'Keys are lower case letters, digits and underscores, up to 40.');
            } elseif (Str::contains((string) $key, config('engagement.app_events.forbidden_properties'))) {
                $fail("properties.{$key}", 'Personal or secret values must not be sent.');
            } elseif (is_string($value) ? ! $this->isText($value, 255) : ! ($value === null || is_bool($value) || is_int($value) || is_float($value))) {
                $fail("properties.{$key}", 'Text up to 255 characters, a number, true, false or null.');
            }
        }

        return $properties;
    }

    /** Valid UTF-8 without control characters (PostgreSQL refuses some of them). */
    private function isText(mixed $value, int $max): bool
    {
        return is_string($value)
            && mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value) <= $max
            && ! preg_match('/[\x00-\x1F\x7F]/', $value);
    }
}
