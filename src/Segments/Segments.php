<?php

namespace Uniparticle\FilamentEngagement\Segments;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Uniparticle\FilamentEngagement\Contracts\SegmentRule;
use Uniparticle\FilamentEngagement\Models\Segment;

/**
 * Segment definitions and their members.
 *
 * A definition is {"match": "all"|"any", "conditions": [{"rule": "...", "exclude": false, ...settings}]}.
 */
class Segments
{
    private const RESERVED = ['rule', 'exclude'];

    /** @return array<string, SegmentRule> */
    public function rules(): array
    {
        return array_map(fn (string $class) => app($class), (array) config('engagement.segments.rules'));
    }

    /** Why segments cannot be used, or null. */
    public function setupProblem(): ?string
    {
        $users = $this->users()->getConnection()->getName();

        return DB::connection(config('engagement.connection'))->getName() === $users
            ? null
            : 'Segments need the analytics tables on the same database connection as your users.';
    }

    /**
     * Checks a definition and returns it in its stored form.
     *
     * @return array{0: array<string, mixed>|null, 1: array<string, array<int, string>>}  [definition, errors]
     */
    public function validate(mixed $definition): array
    {
        if (! is_array($definition)) {
            return [null, ['definition' => ['Required: an object with "match" and "conditions".']]];
        }

        $errors = [];

        foreach (array_diff(array_keys($definition), ['match', 'conditions']) as $unknown) {
            $errors["definition.{$unknown}"][] = 'Unknown field.';
        }

        $match = $definition['match'] ?? 'all';
        if (! in_array($match, ['all', 'any'], true)) {
            $errors['definition.match'][] = 'Must be "all" or "any".';
        }

        $conditions = $definition['conditions'] ?? null;
        $max = (int) config('engagement.segments.max_conditions');

        if (! is_array($conditions) || $conditions === [] || ! array_is_list($conditions) || count($conditions) > $max) {
            $errors['definition.conditions'][] = "Required: a list of 1 to {$max} conditions.";

            return [null, $errors];
        }

        $rules = $this->rules();
        $clean = [];

        foreach ($conditions as $index => $condition) {
            $at = "definition.conditions.{$index}";
            $name = is_array($condition) ? ($condition['rule'] ?? null) : null;

            if (! is_string($name) || ! isset($rules[$name])) {
                $errors["{$at}.rule"][] = 'Must be one of: ' . implode(', ', array_keys($rules)) . '.';

                continue;
            }

            $exclude = $condition['exclude'] ?? false;
            if (! is_bool($exclude)) {
                $errors["{$at}.exclude"][] = 'Must be true or false.';
            }

            $settings = array_filter(
                array_diff_key($condition, array_flip(self::RESERVED)),
                fn ($value) => $value !== null && $value !== '' && $value !== [],
            );
            $validation = $rules[$name]->validation();
            // list rules are written as "ids" and "ids.*"; only the first part is a setting
            $allowed = array_unique(array_map(fn (string $key) => explode('.', $key)[0], array_keys($validation)));

            foreach (array_diff(array_keys($settings), $allowed) as $unknown) {
                $errors["{$at}.{$unknown}"][] = 'Unknown setting for this rule.';
            }

            $validator = Validator::make($settings, $validation);

            foreach ($validator->errors()->toArray() as $field => $messages) {
                $errors["{$at}.{$field}"] = $messages;
            }

            $clean[] = ['rule' => $name, 'exclude' => (bool) $exclude]
                + ($validator->errors()->isEmpty() ? $this->cast($settings, $validation) : $settings);
        }

        return $errors !== [] ? [null, $errors] : [['match' => $match, 'conditions' => $clean], []];
    }

    /**
     * Stores numbers and true/false as such, however they were typed.
     *
     * @param array<string, mixed> $settings  valid values
     * @param array<string, array<int, mixed>|string> $validation
     * @return array<string, mixed>
     */
    private function cast(array $settings, array $validation): array
    {
        foreach ($settings as $name => $value) {
            $each = is_array($value);
            $checks = (array) ($validation[$each ? "{$name}.*" : $name] ?? []);
            $to = match (true) {
                in_array('integer', $checks, true) => 'intval',
                in_array('numeric', $checks, true) => 'floatval',
                in_array('boolean', $checks, true) => 'boolval',
                default                            => null,
            };

            if ($to !== null) {
                $settings[$name] = $each ? array_values(array_map($to, $value)) : $to($value);
            }
        }

        return $settings;
    }

    /**
     * Selects the "user_id" of everyone who matches now.
     *
     * @param array<string, mixed> $definition  as returned by validate()
     */
    public function query(array $definition): Builder
    {
        $rules = $this->rules();
        $model = $this->users();
        $key = $model->getQualifiedKeyName();
        $any = $definition['match'] === 'any';

        // the model's own scopes leave deleted accounts out
        $users = $model->newQuery()->toBase()->select("{$key} as user_id");

        return $users->where(function (Builder $query) use ($definition, $rules, $key, $any) {
            foreach ($definition['conditions'] as $condition) {
                $rule = $rules[$condition['rule']]
                    ?? throw new \RuntimeException("The segment rule {$condition['rule']} no longer exists.");
                $matching = $query->newQuery()
                    ->fromSub($rule->users(array_diff_key($condition, array_flip(self::RESERVED))), 'matching')
                    ->select('matching.user_id')
                    // one null would make "not in" match nobody
                    ->whereNotNull('matching.user_id');

                $query->whereIn($key, $matching, $any ? 'or' : 'and', (bool) $condition['exclude']);
            }
        });
    }

    /** Recomputes who is in the segment. */
    public function refresh(Segment $segment): Segment
    {
        $connection = DB::connection(config('engagement.connection'));

        $connection->transaction(function () use ($connection, $segment) {
            // one refresh of a segment at a time
            Segment::query()->whereKey($segment->id)->lockForUpdate()->first();

            $members = $connection->table(config('engagement.segments.members_table'));
            (clone $members)->where('segment_id', $segment->id)->delete();

            $matching = $connection->query()
                ->fromSub($this->query($segment->definition), 'segment_users')
                ->selectRaw('CAST(? AS bigint), segment_users.user_id', [$segment->id]);

            $size = $members->insertUsing(['segment_id', 'user_id'], $matching);

            $segment->forceFill(['size' => $size, 'refreshed_at' => now()])->save();
        });

        return $segment;
    }

    /** Selects the "user_id" of the members found at the last refresh. */
    public function members(Segment $segment): Builder
    {
        return DB::connection(config('engagement.connection'))
            ->table(config('engagement.segments.members_table') . ' as sm')
            ->select('sm.user_id')
            ->where('sm.segment_id', $segment->id);
    }

    private function users(): \Illuminate\Database\Eloquent\Model
    {
        $class = config('engagement.users.model');

        return new $class();
    }
}
