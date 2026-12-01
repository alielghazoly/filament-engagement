<?php

namespace Uniparticle\FilamentEngagement\Console;

use Illuminate\Console\Command;
use Throwable;
use Uniparticle\FilamentEngagement\Models\Segment;
use Uniparticle\FilamentEngagement\Segments\Segments;

class RefreshSegmentsCommand extends Command
{
    protected $signature = 'engagement:refresh-segments';

    protected $description = 'Recompute the members of every saved segment';

    public function handle(Segments $segments): int
    {
        if ($problem = $segments->setupProblem()) {
            $this->warn($problem);

            return self::SUCCESS;
        }

        $failed = 0;

        // one broken segment must not stop the others
        foreach (Segment::query()->orderBy('id')->lazyById() as $segment) {
            try {
                $segments->refresh($segment);
                $this->info("Segment {$segment->id}: {$segment->size} users.");
            } catch (Throwable $e) {
                report($e);
                $this->error("Segment {$segment->id} could not be refreshed.");
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
