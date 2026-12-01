<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;

/** The response shape of the reporting API. */
trait Responds
{
    /** @param array<string, mixed> $meta */
    private function ok(mixed $data, array $meta = []): JsonResponse
    {
        return new JsonResponse(
            ['status_code' => 200, 'message' => 'OK', 'data' => $data] + ($meta ? ['meta' => $meta] : []),
            200,
            [],
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /** @param array<string, array<int, string>> $errors */
    private function invalid(array $errors): JsonResponse
    {
        return new JsonResponse(['status_code' => 422, 'message' => 'Invalid request.', 'errors' => $errors], 422);
    }
}
