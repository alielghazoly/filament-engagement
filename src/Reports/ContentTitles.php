<?php

namespace Uniparticle\FilamentEngagement\Reports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Uniparticle\FilamentEngagement\Audiences\Audiences;

/** Names for the content in a report, for types that the audiences config knows a model for. */
class ContentTitles
{
    public function __construct(private Audiences $audiences) {}

    /**
     * @param array<int, array<string, mixed>> $rows  each with content_type and content_id
     * @return array<int, array<string, mixed>>       the rows, each with a title (null when unknown)
     */
    public function add(array $rows): array
    {
        $titles = [];

        foreach (collect($rows)->groupBy('content_type') as $type => $items) {
            $titles[$type] = $this->titles((string) $type, $items->pluck('content_id')->all());
        }

        return array_map(fn (array $row) => array_slice($row, 0, 2, true)
            + ['title' => $titles[$row['content_type']][$row['content_id']] ?? null]
            + $row, $rows);
    }

    /**
     * @param array<int, string> $ids
     * @return array<string, string>
     */
    private function titles(string $type, array $ids): array
    {
        $definition = collect($this->audiences->all())->firstWhere('record_as', $type);

        if ($definition === null) {
            return [];
        }

        /** @var Model $model */
        $model = new $definition['model']();
        $integer = in_array($model->getKeyType(), ['int', 'integer'], true);

        // ids come from apps: one of the wrong shape would make the database refuse the whole query
        $ids = array_filter($ids, fn (string $id) => $integer ? ctype_digit($id) && strlen($id) <= 18 : Str::isUuid($id));

        if ($ids === []) {
            return [];
        }

        return $model->newQuery()
            ->withoutGlobalScope(SoftDeletingScope::class) // deleted items keep their history
            ->whereIn($model->getKeyName(), array_values($ids))
            ->get()
            ->mapWithKeys(fn (Model $item) => [(string) $item->getKey() => $item->getAttributes()[$definition['title']] ?? null])
            ->filter()
            ->all();
    }
}
