<?php

namespace Uniparticle\FilamentEngagement\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Uniparticle\FilamentEngagement\Models\Segment;
use Uniparticle\FilamentEngagement\Reports\ReportQuery;
use Uniparticle\FilamentEngagement\Segments\Segments;

class SegmentController
{
    use Paginates;
    use ReadsBody;
    use Responds;

    private const NAME = ['string', 'max:100'];

    private const DESCRIPTION = ['nullable', 'string', 'max:500'];

    public function __construct(private Segments $segments) {}

    /** The conditions a definition can use. */
    public function rules(Request $request): JsonResponse
    {
        $rules = [];

        foreach ($this->segments->rules() as $name => $rule) {
            $settings = [];

            foreach ($rule->validation() as $setting => $checks) {
                $settings[$setting] = array_values(array_filter(array_map(
                    fn ($check) => is_string($check) || $check instanceof \Stringable ? (string) $check : null,
                    (array) $checks,
                )));
            }

            $rules[] = ['rule' => $name, 'label' => $rule->label(), 'settings' => (object) $settings];
        }

        return $this->ok($rules);
    }

    public function index(Request $request): JsonResponse
    {
        [$values, $errors] = $this->parameters($request);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $query = Segment::query()->orderByDesc('id');
        $total = (clone $query)->count();

        return $this->ok(
            $query->forPage((int) $values['page'], (int) $values['per_page'])->get()->map($this->present(...))->all(),
            ['pagination' => $this->pagination($values, $total)],
        );
    }

    public function show(int $segment): JsonResponse
    {
        $found = Segment::query()->find($segment);

        return $found === null ? $this->missing() : $this->ok($this->present($found));
    }

    /** How many users a definition matches, without saving it. */
    public function preview(Request $request): JsonResponse
    {
        if ($problem = $this->segments->setupProblem()) {
            return $this->unavailable($problem);
        }

        [$body, $errors] = $this->body($request, ['definition' => ['required', 'array']]);
        [$definition, $problems] = isset($errors['definition']) ? [null, []] : $this->segments->validate($body['definition'] ?? null);

        if ($errors + $problems !== []) {
            return $this->invalid($errors + $problems);
        }

        return $this->ok(['size' => $this->segments->query($definition)->count()]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($problem = $this->segments->setupProblem()) {
            return $this->unavailable($problem);
        }

        [$body, $errors] = $this->body($request, [
            'name'        => ['required', ...self::NAME],
            'description' => self::DESCRIPTION,
            'definition'  => ['required', 'array'],
        ]);
        [$definition, $problems] = isset($errors['definition']) ? [null, []] : $this->segments->validate($body['definition'] ?? null);

        if ($errors + $problems !== []) {
            return $this->invalid($errors + $problems);
        }

        $segment = Segment::query()->create([
            'name'        => $body['name'],
            'description' => $body['description'] ?? null,
            'definition'  => $definition,
            'created_by'  => $this->actor($request),
        ]);

        return $this->ok($this->present($this->segments->refresh($segment)))->setStatusCode(201);
    }

    public function update(Request $request, int $segment): JsonResponse
    {
        if ($problem = $this->segments->setupProblem()) {
            return $this->unavailable($problem);
        }

        $found = Segment::query()->find($segment);

        if ($found === null) {
            return $this->missing();
        }

        [$body, $errors] = $this->body($request, [
            'name'        => ['sometimes', 'required', ...self::NAME],
            'description' => self::DESCRIPTION,
            'definition'  => ['sometimes', 'required', 'array'],
        ]);

        $definition = null;

        if (array_key_exists('definition', $body) && ! isset($errors['definition'])) {
            [$definition, $problems] = $this->segments->validate($body['definition']);
            $errors += $problems;
        }

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $found->fill(array_intersect_key($body, array_flip(['name', 'description'])));

        if ($definition !== null) {
            $found->definition = $definition;
        }

        $found->save();

        return $this->ok($this->present($definition === null ? $found : $this->segments->refresh($found)));
    }

    public function destroy(int $segment): JsonResponse
    {
        $found = Segment::query()->find($segment);

        if ($found === null) {
            return $this->missing();
        }

        $found->delete();

        return $this->ok(['id' => $segment, 'deleted' => true]);
    }

    public function refresh(int $segment): JsonResponse
    {
        if ($problem = $this->segments->setupProblem()) {
            return $this->unavailable($problem);
        }

        $found = Segment::query()->find($segment);

        return $found === null ? $this->missing() : $this->ok($this->present($this->segments->refresh($found)));
    }

    /** The members found at the last refresh. */
    public function users(Request $request, int $segment): JsonResponse
    {
        $found = Segment::query()->find($segment);

        if ($found === null) {
            return $this->missing();
        }

        [$values, $errors] = $this->parameters($request);

        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $members = $this->segments->members($found);
        $total = (clone $members)->count();
        $ids = $members->orderBy('sm.user_id')
            ->forPage((int) $values['page'], (int) $values['per_page'])
            ->pluck('sm.user_id')->map(fn ($id) => (int) $id)->all();

        $profiles = ReportQuery::directoryProblem() === null ? ReportQuery::directory()->profiles($ids) : [];

        $key = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);

        Log::info('Analytics user data accessed', [
            'api_key_id' => $key->id,
            'api_key'    => $key->name,
            'report'     => "segments/{$found->id}/users",
            'page'       => (int) $values['page'],
            'returned'   => count($ids),
            'ip'         => $request->ip(),
        ]);

        return $this->ok(
            array_map(fn (int $id) => ['user_id' => $id] + ($profiles[$id] ?? ['name' => null, 'units' => []]), $ids),
            [
                'refreshed_at' => $found->refreshed_at?->toIso8601String(),
                'pagination'   => $this->pagination($values, $total),
            ],
        );
    }

    /** @return array<string, mixed> */
    private function present(Segment $segment): array
    {
        return [
            'id'           => $segment->id,
            'name'         => $segment->name,
            'description'  => $segment->description,
            'definition'   => $segment->definition,
            'size'         => $segment->size,
            'refreshed_at' => $segment->refreshed_at?->toIso8601String(),
            'created_by'   => $segment->created_by,
            'created_at'   => $segment->created_at?->toIso8601String(),
        ];
    }

    private function actor(Request $request): string
    {
        return mb_substr('api: ' . $request->attributes->get(AuthenticateApiKey::ATTRIBUTE)->name, 0, 150);
    }

    private function missing(): JsonResponse
    {
        return new JsonResponse(['status_code' => 404, 'message' => 'No such segment.'], 404);
    }

    private function unavailable(string $message): JsonResponse
    {
        return new JsonResponse(['status_code' => 503, 'message' => $message], 503);
    }
}
