<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Uniparticle\FilamentEngagement\Push\Preferences;
use Uniparticle\FilamentEngagement\Tracking\Visit;

/** The signed-in app user's own push preferences. */
class PushPreferencesController
{
    use ReadsBody;
    use Responds;

    public function show(Preferences $preferences): JsonResponse
    {
        $user = Visit::user();

        return $user === null ? $this->unauthenticated() : $this->ok($preferences->get((int) $user[0]));
    }

    public function update(Request $request, Preferences $preferences): JsonResponse
    {
        $user = Visit::user();

        if ($user === null) {
            return $this->unauthenticated();
        }

        [$body, $errors] = $this->body($request, [
            'marketing'         => [],
            'device_permission' => [],
        ]);

        // true, false or null only: "false" as text must not become true
        foreach (['marketing' => false, 'device_permission' => true] as $field => $nullable) {
            if (array_key_exists($field, $body) && ! is_bool($body[$field]) && ! ($nullable && $body[$field] === null)) {
                $errors[$field] = [$nullable ? 'Must be true, false or null.' : 'Must be true or false.'];
            }
        }

        if ($body === [] && $errors === []) {
            $errors['body'] = ['Send "marketing" or "device_permission".'];
        }

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        return $this->ok($preferences->set((int) $user[0], $body));
    }

    private function unauthenticated(): JsonResponse
    {
        return new JsonResponse(['status_code' => 401, 'message' => 'UNAUTHENTICATED'], 401);
    }
}
