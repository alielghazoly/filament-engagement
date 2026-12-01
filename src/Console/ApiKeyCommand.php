<?php

namespace Uniparticle\FilamentEngagement\Console;

use Illuminate\Console\Command;
use Uniparticle\FilamentEngagement\Models\ApiKey;

class ApiKeyCommand extends Command
{
    protected $signature = 'engagement:api-key
        {action : create, list or revoke}
        {target? : the name of the new key, or the id of the key to revoke}
        {--users : also allow the user lists, which contain names and units}
        {--segments : also allow creating and refreshing segments}
        {--send : also allow sending push campaigns}
        {--days=365 : days until a new key expires, 0 for never}';

    protected $description = 'Manage the keys of the analytics APIs';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'create' => $this->create(),
            'list'   => $this->list(),
            'revoke' => $this->revoke(),
            default  => $this->refuse('Choose create, list or revoke.'),
        };
    }

    private function create(): int
    {
        $name = trim((string) $this->argument('target'));
        $days = (string) $this->option('days');

        if ($name === '' || mb_strlen($name) > 100 || ! ctype_digit($days) || (int) $days > 3650) {
            return $this->refuse('Give a name of up to 100 characters, and --days between 0 and 3650.');
        }

        $abilities = array_merge([ApiKey::REPORTS], array_values(array_filter(
            [ApiKey::USERS, ApiKey::SEGMENTS, ApiKey::SEND],
            fn (string $ability) => $this->option($ability),
        )));
        [$key, $token] = ApiKey::issue($name, $abilities, (int) $days > 0 ? now()->addDays((int) $days) : null);

        $this->info("Key {$key->id} created for \"{$name}\": " . implode(', ', $abilities)
            . ($key->expires_at ? ", expires {$key->expires_at->toDateString()}." : ', never expires.'));
        $this->line($token);
        $this->warn('Copy it now: it is not stored and cannot be shown again.');

        return self::SUCCESS;
    }

    private function list(): int
    {
        $this->table(
            ['Id', 'Name', 'Access', 'Status', 'Expires', 'Last used'],
            ApiKey::query()->orderBy('id')->get()->map(fn (ApiKey $key) => [
                $key->id,
                $key->name,
                implode(', ', $key->abilities),
                $key->status(),
                $key->expires_at?->toDateString() ?? 'never',
                $key->last_used_at?->toDateTimeString() ?? 'never',
            ])->all(),
        );

        return self::SUCCESS;
    }

    private function revoke(): int
    {
        $id = (string) $this->argument('target');
        $key = ctype_digit($id) && strlen($id) <= 18 ? ApiKey::query()->find((int) $id) : null;

        if ($key === null) {
            return $this->refuse('No key with that id. See "engagement:api-key list".');
        }

        $key->update(['revoked_at' => $key->revoked_at ?? now()]);
        $this->info("Key {$key->id} (\"{$key->name}\") is revoked.");

        return self::SUCCESS;
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
