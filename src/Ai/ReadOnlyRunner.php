<?php

namespace Uniparticle\FilamentEngagement\Ai;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Runs model-written SQL as a database user that can only read the analytics tables. */
class ReadOnlyRunner
{
    private bool $verified = false;

    public function __construct(private SqlGuard $guard) {}

    public static function isConfigured(): bool
    {
        return config('database.connections.' . config('engagement.ai.connection')) !== null;
    }

    /**
     * @return array{columns: array<int, string>, rows: array<int, array<string, mixed>>, truncated: bool}
     */
    public function run(string $sql): array
    {
        $sql = $this->guard->check($sql);
        $limit = (int) config('engagement.ai.max_rows');

        $this->verify();
        $connection = $this->connection();

        $connection->beginTransaction();

        try {
            $connection->statement('SET TRANSACTION READ ONLY');
            $connection->statement('SET LOCAL statement_timeout = ' . (int) config('engagement.ai.statement_timeout_ms'));

            $rows = $connection->select(
                "SELECT * FROM (\n{$sql}\n) AS engagement_result LIMIT " . ($limit + 1),
            );
        } finally {
            $connection->rollBack();
        }

        $truncated = count($rows) > $limit;
        $rows = array_map(fn ($row) => (array) $row, array_slice($rows, 0, $limit));

        return [
            'columns'   => $rows === [] ? [] : array_keys($rows[0]),
            'rows'      => $rows,
            'truncated' => $truncated,
        ];
    }

    /** Refuse to run if this database user can read anything besides the analytics tables. */
    public function verify(): void
    {
        if ($this->verified) {
            return;
        }

        $connection = $this->connection();

        if ($connection->selectOne("SELECT current_setting('is_superuser') AS value")->value !== 'off') {
            throw new RuntimeException('The analytics reader connection uses a superuser. Run: php artisan engagement:setup-reader');
        }

        $others = $connection->select(
            "SELECT n.nspname || '.' || c.relname AS name
             FROM pg_class c
             JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relkind IN ('r', 'v', 'm', 'p', 'f')
               AND n.nspname <> 'information_schema' AND n.nspname !~ '^pg_'
               AND c.oid IS DISTINCT FROM to_regclass(?)
               AND c.oid IS DISTINCT FROM to_regclass(?)
               AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = c.oid AND d.deptype = 'e')
               AND has_schema_privilege(n.oid, 'USAGE')
               AND has_any_column_privilege(c.oid, 'SELECT')
             LIMIT 3",
            [config('engagement.table'), config('engagement.app_events.table')],
        );

        if ($others !== []) {
            throw new RuntimeException(
                'The analytics reader can read other tables (' . implode(', ', array_column($others, 'name'))
                . '). Remove those grants before using the assistant.',
            );
        }

        $this->verified = true;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('engagement.ai.connection'));
    }
}
