<?php

namespace Uniparticle\FilamentEngagement\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

class SetupReaderCommand extends Command
{
    protected $signature = 'engagement:setup-reader {--print : Only print the SQL, for a DBA to run}';

    protected $description = 'Create the database user the AI assistant queries with (read access to the analytics tables only)';

    public function handle(): int
    {
        $username = (string) config('engagement.ai.reader.username');
        $password = (string) config('engagement.ai.reader.password');
    
        if (! preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $username) || strlen($password) < 12) {
            $this->error('Set ENGAGEMENT_READER_USERNAME (lower case, digits, underscores) and ENGAGEMENT_READER_PASSWORD (12+ characters).');

            return self::FAILURE;
        }

        /** @var Connection $connection */
        $connection = DB::connection(config('engagement.connection'));

        $role = $connection->selectOne(
            'SELECT rolsuper, rolname = current_user AS is_current FROM pg_roles WHERE rolname = ?',
            [$username],
        );

        // never turn the application's own user (or a superuser) read-only
        if ($role !== null && ($role->rolsuper || $role->is_current)) {
            $this->error("{$username} is a superuser or the application's own database user. Choose a new, dedicated name.");

            return self::FAILURE;
        }

        $statements = $this->statements($connection, $username, $this->option('print') ? 'CHANGE_ME' : $password, $role !== null);

        if ($this->option('print')) {
            foreach ($statements as $statement) {
                $this->line($statement . ';');
            }

            return self::SUCCESS;
        }

        $connection->transaction(function () use ($connection, $statements) {
            foreach ($statements as $statement) {
                $connection->unprepared($statement);
            }
        });

        $this->info("Database user {$username} can now read the two analytics tables only.");

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function statements(Connection $connection, string $username, string $password, bool $exists): array
    {
        $grammar = $connection->getQueryGrammar();
        $user = '"' . $username . '"';
        $database = $grammar->wrap($connection->getDatabaseName());
        $schema = $connection->selectOne('SELECT current_schema() AS name')->name;
        $quoted = $connection->getPdo()->quote($password);

        return [
            ($exists ? 'ALTER' : 'CREATE') . " ROLE {$user} LOGIN PASSWORD {$quoted}",
            "GRANT CONNECT ON DATABASE {$database} TO {$user}",
            'GRANT USAGE ON SCHEMA ' . $grammar->wrap($schema) . " TO {$user}",
            // start clean, so grants from an earlier version do not linger
            'REVOKE ALL ON ALL TABLES IN SCHEMA ' . $grammar->wrap($schema) . " FROM {$user}",
            'GRANT SELECT ON ' . $grammar->wrapTable(config('engagement.table')) . ', '
                . $grammar->wrapTable(config('engagement.app_events.table')) . " TO {$user}",
            "ALTER ROLE {$user} SET default_transaction_read_only = on",
        ];
    }
}
