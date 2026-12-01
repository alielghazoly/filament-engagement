<?php

namespace Uniparticle\FilamentEngagement\Http;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Uniparticle\FilamentEngagement\Models\ApiKey;

class AuthenticateApiKey
{
    public const ATTRIBUTE = 'engagement.api_key';

    public function handle(Request $request, Closure $next, string $ability)
    {
        $key = ApiKey::usable($request->bearerToken());

        if ($key === null) {
            return new JsonResponse(['status_code' => 401, 'message' => 'UNAUTHENTICATED'], 401);
        }

        if (! $key->allows($ability)) {
            return new JsonResponse(['status_code' => 403, 'message' => "This key does not have \"{$ability}\" access."], 403);
        }

        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->update(['last_used_at' => now()]);
        }

        $request->attributes->set(self::ATTRIBUTE, $key);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
