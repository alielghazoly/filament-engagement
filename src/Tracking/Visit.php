<?php

namespace Uniparticle\FilamentEngagement\Tracking;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Who is calling: the columns shared by every event of one HTTP request. */
class Visit
{
    private const REQUEST_ID = 'engagement.request_id';

    /**
     * The authenticated user from the configured guards.
     *
     * @return array{0: int|string, 1: string}|null  [id, guard]
     */
    public static function user(): ?array
    {
        foreach (config('engagement.guards') as $guard) {
            try {
                $user = auth()->guard($guard)->user();
            } catch (Throwable) {
                continue; // an invalid or expired token means "guest"
            }

            if ($user !== null) {
                return [$user->getAuthIdentifier(), $guard];
            }
        }

        return null;
    }

    /**
     * @param array{0: int|string, 1: string}|null $user
     * @return array<string, mixed>
     */
    public static function attributes(Request $request, ?array $user): array
    {
        if (! $request->attributes->has(self::REQUEST_ID)) {
            $request->attributes->set(self::REQUEST_ID, (string) Str::uuid());
        }

        [$id, $guard] = $user ?? [null, null];

        return [
            'request_id'  => $request->attributes->get(self::REQUEST_ID),
            'user_id'     => is_numeric($id) ? (int) $id : null,
            'user_guard'  => $guard,
            'is_guest'    => $user === null,
            'visitor_key' => $user === null ? 'guest:' . self::fingerprint($request) : Str::limit("user:{$guard}:{$id}", 100, ''),
            'platform'    => self::header($request, 'platform'),
            'app_version' => self::header($request, 'app_version'),
            'occurred_at' => now()->format('Y-m-d H:i:s'),
        ];
    }

    /** Anonymous, non-reversible id. The raw IP address is never stored. */
    private static function fingerprint(Request $request): string
    {
        $device = $request->header(config('engagement.headers.device'));
        $source = $device ?: $request->ip() . '|' . $request->userAgent();

        return substr(hash_hmac('sha256', (string) $source, (string) config('app.key')), 0, 40);
    }

    /** Headers are client controlled: keep a short, plain value. */
    private static function header(Request $request, string $key): ?string
    {
        $value = $request->header(config("engagement.headers.{$key}"));

        if (! is_string($value)) {
            return null;
        }

        return substr((string) preg_replace('/[^A-Za-z0-9._+\- ]/', '', $value), 0, 32) ?: null;
    }
}
