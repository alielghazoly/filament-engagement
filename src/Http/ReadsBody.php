<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

trait ReadsBody
{
    /**
     * The JSON object sent, checked against the rules. Fields without a rule are refused.
     *
     * @param array<string, array<int, mixed>> $rules  top level fields
     * @return array{0: array<string, mixed>, 1: array<string, array<int, string>>}  [body, errors]
     */
    private function body(Request $request, array $rules): array
    {
        $body = $request->json()->all();

        if ($body !== [] && array_is_list($body)) {
            return [[], ['body' => ['Send a JSON object.']]];
        }

        $errors = [];

        foreach (array_diff(array_keys($body), array_keys($rules)) as $unknown) {
            $errors[mb_substr((string) $unknown, 0, 40)][] = 'Unknown field.';
        }

        $errors += Validator::make($body, $rules)->errors()->toArray();

        return [$body, $errors];
    }
}
