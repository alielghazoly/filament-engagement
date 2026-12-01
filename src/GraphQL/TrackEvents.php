<?php

namespace Uniparticle\FilamentEngagement\GraphQL;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Nuwave\Lighthouse\Exceptions\AuthenticationException;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;
use Throwable;
use Uniparticle\FilamentEngagement\Ingest\ContentResolver;
use Uniparticle\FilamentEngagement\Ingest\EventValidator;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Tracking\Visit;

/**
 * The `trackEvents` mutation. Valid events are stored even when others in the batch are not,
 * and sending an event again is harmless, so apps can retry freely.
 */
class TrackEvents
{
    /** Not counted as application usage. */
    public const NAME = 'trackEvents';

    public function __construct(private EventValidator $validator, private ContentResolver $contents) {}

    /**
     * @param array{platform?: ?string, app_version?: ?string, events: array<int, array<string, mixed>>} $args
     * @return array<string, mixed>
     *
     * @throws AuthenticationException
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): array
    {
        if (! config('engagement.enabled')) {
            return $this->response(503, 'Event collection is switched off. Keep the events and retry later.');
        }

        $request = $context->request();
        $user = Visit::user();

        // counted per call, so repeating the mutation under aliases does not get around the limit
        if (($wait = $this->throttle($request, $user)) !== null) {
            return $this->response(429, 'Too many requests. Retry later.', ['retry_after' => $wait]);
        }

        // a bad token must not silently turn a user's events into anonymous ones
        if ($user === null && ($request->bearerToken() !== null || ! config('engagement.app_events.allow_guests'))) {
            throw new AuthenticationException(AuthenticationException::MESSAGE);
        }

        if (strlen($request->getContent()) > 1024 * (int) config('engagement.app_events.max_payload_kb')) {
            return $this->response(413, 'The request is too large. Send fewer events.');
        }

        $events = array_values($args['events']);
        $max = (int) config('engagement.app_events.max_batch');

        if ($events === [] || count($events) > $max) {
            return $this->response(422, "Send 1 to {$max} events.");
        }

        $defaults = ['platform' => $args['platform'] ?? null, 'app_version' => $args['app_version'] ?? null];
        $valid = [];
        $errors = [];

        foreach ($events as $index => $event) {
            [$clean, $problems] = $this->validator->check($event, $defaults, $user[0] ?? null);
            $problems === [] ? $valid[$index] = $clean : $errors[$index] = $problems;
        }

        try {
            [$valid, $unresolved] = $this->contents->resolve($valid, $user[0] ?? null);
            $errors += $unresolved;
            $stored = $valid === [] ? 0 : AppEvent::query()->insertOrIgnore($this->rows($valid, $request, $user));
        } catch (Throwable $e) {
            report($e);

            return $this->response(503, 'The events could not be stored. Retry later.');
        }

        ksort($errors);

        return $this->response(200, 'Events received.', [
            'accepted'   => $stored,
            'duplicates' => count($valid) - $stored,
            'rejected'   => array_map(fn (int $index) => [
                'index'    => $index,
                'event_id' => $this->echoedId($events[$index]['event_id'] ?? null),
                'errors'   => array_map(
                    fn (string $field, array $messages) => ['field_name' => $this->clean($field), 'messages' => $messages],
                    array_keys($errors[$index]),
                    array_values($errors[$index]),
                ),
            ], array_keys($errors)),
        ]);
    }

    /**
     * Per signed-in user, or per device for guests, who are also limited by address.
     *
     * @param array{0: int|string, 1: string}|null $user
     * @return int|null seconds to wait when over a limit
     */
    private function throttle(Request $request, ?array $user): ?int
    {
        $settings = config('engagement.app_events.mutation');
        $perCaller = (int) $settings['rate_limit_per_minute'];

        $limits = $user !== null
            ? ["user:{$user[1]}:{$user[0]}" => $perCaller]
            : ['guest:' . $request->ip() . '|' . $request->header(config('engagement.headers.device')) => $perCaller];

        // a caller chooses its own device id
        if ($user === null && (int) $settings['guest_ip_rate_limit_per_minute'] > 0) {
            $limits['guest-address:' . $request->ip()] = (int) $settings['guest_ip_rate_limit_per_minute'];
        }

        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key = 'engagement-events:' . sha1($key), $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        foreach (array_keys($limits) as $key) {
            RateLimiter::hit('engagement-events:' . sha1($key));
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $events
     * @param array{0: int|string, 1: string}|null $user
     * @return array<int, array<string, mixed>>
     */
    private function rows(array $events, Request $request, ?array $user): array
    {
        $visit = Visit::attributes($request, $user);
        $received = now()->format('Y-m-d H:i:s');

        return array_values(array_map(fn (array $event) => array_merge($visit, $event, [
            'properties'  => $event['properties'] === null ? null : json_encode($event['properties'], JSON_UNESCAPED_UNICODE),
            'source'      => 'api',
            'received_at' => $received,
        ]), $events));
    }

    /** Client text returned in the response must be valid UTF-8. */
    private function clean(string $text): string
    {
        return mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    private function echoedId(mixed $id): ?string
    {
        return is_string($id) ? $this->clean(substr($id, 0, 36)) : null;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function response(int $status, string $message, array $values = []): array
    {
        return $values + [
            'status_code' => $status,
            'message'     => $message,
            'accepted'    => 0,
            'duplicates'  => 0,
            'rejected'    => [],
            'retry_after' => null,
        ];
    }
}
