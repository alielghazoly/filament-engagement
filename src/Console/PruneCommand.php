<?php

namespace Uniparticle\FilamentEngagement\Console;

use Illuminate\Console\Command;
use Uniparticle\FilamentEngagement\Models\EngagementEvent;
use Uniparticle\FilamentEngagement\Models\AppEvent;

class PruneCommand extends Command
{
    protected $signature = 'engagement:prune {--days= : Override the retention of the usage log}';

    protected $description = 'Delete usage data older than the retention periods';

    public function handle(): int
    {
        $this->prune(EngagementEvent::class, 'usage log entries', (int) ($this->option('days') ?? config('engagement.retention_days')));

        // app events are history for reporting: only their own setting removes them
        $this->prune(AppEvent::class, 'app events', (int) config('engagement.app_events.retention_days'));

        return self::SUCCESS;
    }

    /** @param class-string<\Illuminate\Database\Eloquent\Model> $model */
    private function prune(string $model, string $label, int $days): void
    {
        if ($days < 1) {
            $this->info("Retention is not set for {$label}; nothing deleted.");

            return;
        }

        $cutoff = now()->subDays($days)->format('Y-m-d H:i:s');
        $total = 0;

        // small batches keep locks short on a busy table
        do {
            $ids = $model::query()->where('occurred_at', '<', $cutoff)->limit(5000)->pluck('id');
            $total += $ids->isEmpty() ? 0 : $model::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 5000);

        $this->info("Deleted {$total} {$label} older than {$days} days.");
    }
}
