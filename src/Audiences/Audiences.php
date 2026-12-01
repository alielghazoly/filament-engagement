<?php

namespace Uniparticle\FilamentEngagement\Audiences;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Uniparticle\FilamentEngagement\Models\AppEvent;

/**
 * "Which users engaged with this item?" Signals come from the app events table
 * and from tables your application already keeps (for example read receipts).
 */
class Audiences
{
    private const DEFAULT_SOURCES = [
        'opened'  => ['label' => 'Opened it', 'action' => 'open'],
        'clicked' => ['label' => 'Tapped it', 'action' => 'click'],
    ];

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        $definitions = [];

        foreach ((array) config('engagement.audiences') as $key => $definition) {
            $definitions[$key] = $definition + [
                'label'     => Str::headline($key),
                'title'     => 'title',
                'where'     => [],
                'record_as' => $key,
                'sources'   => self::DEFAULT_SOURCES,
            ];
        }

        return $definitions;
    }

    /** @return array<string, mixed>|null */
    public function find(?string $key): ?array
    {
        return $key === null ? null : ($this->all()[$key] ?? null);
    }

    /** @return array<int|string, string> id => label, newest first */
    public function items(string $key, ?string $search = null): array
    {
        $definition = $this->find($key);

        if ($definition === null) {
            return [];
        }

        $query = $this->itemQuery($definition);
        $model = $query->getModel();

        if (filled($search)) {
            $query->where(function (Builder $q) use ($definition, $search, $model) {
                $q->where($definition['title'], 'ilike', '%' . addcslashes($search, '%_\\') . '%');

                if ($this->validKey($model, $search)) {
                    $q->orWhere($model->getKeyName(), $search);
                }
            });
        }

        return $query
            ->orderByDesc($model->usesTimestamps() ? $model->getCreatedAtColumn() : $model->getKeyName())
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Model $item) => [$item->getKey() => $this->label($definition, $item)])
            ->all();
    }

    public function itemLabel(string $key, ?string $id): ?string
    {
        $definition = $this->find($key);

        if ($definition === null || $id === null) {
            return null;
        }

        $query = $this->itemQuery($definition);

        if (! $this->validKey($query->getModel(), $id)) {
            return null;
        }

        $item = $query->whereKey($id)->first();

        return $item === null ? null : $this->label($definition, $item);
    }

    /** Why audiences cannot be built, or null. */
    public function setupProblem(): ?string
    {
        $default = config('database.default');
        $events = config('engagement.connection') ?: $default;
        $users = $this->userModel()->getConnectionName() ?: $default;

        return $events === $users
            ? null
            : 'Audiences need the analytics tables on the same database connection as your users.';
    }

    /**
     * Users who match any of the chosen signals, with engagement_times, engagement_last_at
     * and engagement_signals added to each.
     *
     * @param array<int, string> $signals  keys of the audience's sources
     */
    public function users(string $key, string $id, array $signals, ?string $from = null, ?string $until = null): Builder
    {
        $definition = $this->find($key) ?? throw new InvalidArgumentException("Unknown audience {$key}.");
        $users = $this->userModel();
        $connection = $users->getConnection();
        $union = null;

        foreach (array_intersect(array_keys($definition['sources']), $signals) as $signal) {
            $source = $definition['sources'][$signal];

            if (isset($source['table'])) {
                $at = $source['at'];
                $query = $connection->table($source['table'])
                    ->select(($source['user'] ?? 'user_id') . ' as user_id')
                    ->selectRaw('CAST(? AS text) AS signal_name, ' . $connection->getQueryGrammar()->wrap($at) . ' AS happened_at', [$signal])
                    ->where($source['item'], $id)
                    ->whereNotNull($at);
            } else {
                $at = 'occurred_at';
                $query = $connection->table((new AppEvent())->getTable())
                    ->select('user_id')
                    ->selectRaw('CAST(? AS text) AS signal_name, occurred_at AS happened_at', [$signal])
                    ->where('content_type', $definition['record_as'])
                    ->where('content_id', $id)
                    ->where('action', $source['action'])
                    ->when($source['section'] ?? null, fn ($q, $section) => $q->where('section', $section))
                    ->whereIn('user_guard', config('engagement.guards')); // guests and other guards are not these users
            }

            $query
                ->when($from, fn ($q) => $q->where($at, '>=', "{$from} 00:00:00"))
                ->when($until, fn ($q) => $q->where($at, '<=', "{$until} 23:59:59"));

            $union = $union === null ? $query : $union->unionAll($query);
        }

        if ($union === null) {
            return $users->newQuery()->whereRaw('1 = 0');
        }

        $grouped = $connection->query()
            ->fromSub($union, 'engagement_signal_rows')
            ->selectRaw("user_id, COUNT(*) AS engagement_times, MAX(happened_at) AS engagement_last_at, STRING_AGG(DISTINCT signal_name, ',') AS engagement_signals")
            ->groupBy('user_id');

        return $users->newQuery()
            ->select([
                $users->getTable() . '.*',
                'engagement_audience.engagement_times',
                'engagement_audience.engagement_last_at',
                'engagement_audience.engagement_signals',
            ])
            ->joinSub($grouped, 'engagement_audience', 'engagement_audience.user_id', '=', $users->getQualifiedKeyName());
    }

    /** Anonymous visitors who engaged: they can be counted but not notified. */
    public function anonymousCount(string $key, string $id, array $signals, ?string $from = null, ?string $until = null): int
    {
        $definition = $this->find($key);
        $sources = array_filter(
            array_map(fn (string $signal) => $definition['sources'][$signal] ?? null, $signals),
            fn (?array $source) => isset($source['action']),
        );

        if ($sources === []) {
            return 0;
        }

        return AppEvent::query()
            ->where('content_type', $definition['record_as'])
            ->where('content_id', $id)
            ->where('is_guest', true)
            ->where(function (Builder $query) use ($sources) {
                foreach ($sources as $source) {
                    $query->orWhere(fn (Builder $q) => $q
                        ->where('action', $source['action'])
                        ->when($source['section'] ?? null, fn (Builder $q, $section) => $q->where('section', $section)));
                }
            })
            ->when($from, fn ($q) => $q->where('occurred_at', '>=', "{$from} 00:00:00"))
            ->when($until, fn ($q) => $q->where('occurred_at', '<=', "{$until} 23:59:59"))
            ->distinct()
            ->count('visitor_key');
    }

    public function userModel(): Model
    {
        $class = config('engagement.users.model');

        return new $class();
    }

    /** @param array<string, mixed> $definition */
    private function itemQuery(array $definition): Builder
    {
        $query = $definition['model']::query();

        foreach ($definition['where'] as $column => $value) {
            is_array($value) ? $query->whereIn($column, $value) : $query->where($column, $value);
        }

        return $query;
    }

    /** @param array<string, mixed> $definition */
    private function label(array $definition, Model $item): string
    {
        $key = (string) $item->getKey();
        $short = Str::isUuid($key) ? substr($key, 0, 8) : $key;
        $title = $item->getAttributes()[$definition['title']] ?? null;

        return "#{$short} · " . Str::limit($title ?: 'Untitled', 70);
    }

    /** Guards the database against ids of the wrong shape. */
    private function validKey(Model $model, string $id): bool
    {
        if (in_array($model->getKeyType(), ['int', 'integer'], true)) {
            return ctype_digit($id) && strlen($id) <= 18;
        }

        // string keys here are UUIDs (for example notifications)
        return Str::isUuid($id);
    }
}
