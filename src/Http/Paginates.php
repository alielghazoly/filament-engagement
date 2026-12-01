<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** page and per_page of the management endpoints. */
trait Paginates
{
    /**
     * @param array<string, array<int, mixed>> $extra  validation rules of the endpoint's other parameters
     * @return array{0: array<string, mixed>, 1: array<string, array<int, string>>}  [values, errors]
     */
    private function parameters(Request $request, array $extra = [], bool $paged = true): array
    {
        $rules = $extra + ($paged ? [
            'page'     => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . (int) config('engagement.reports.max_per_page')],
        ] : []);

        $input = $request->query();
        $errors = [];

        foreach (array_diff(array_keys($input), array_keys($rules)) as $unknown) {
            $errors[mb_substr((string) $unknown, 0, 40)][] = 'Unknown parameter.';
        }

        $errors += Validator::make($input, $rules)->errors()->toArray();
        $values = array_filter($input, fn ($value) => $value !== null) + ['page' => 1, 'per_page' => 25];

        return [$values, $errors];
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, int>
     */
    private function pagination(array $values, int $total): array
    {
        return [
            'page'      => (int) $values['page'],
            'per_page'  => (int) $values['per_page'],
            'total'     => $total,
            'last_page' => max(1, (int) ceil($total / (int) $values['per_page'])),
        ];
    }
}
