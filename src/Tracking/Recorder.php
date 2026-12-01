<?php

namespace Uniparticle\FilamentEngagement\Tracking;

use Throwable;
use Uniparticle\FilamentEngagement\Models\AppEvent;
use Uniparticle\FilamentEngagement\Models\EngagementEvent;

/**
 * Buffers events during a request and writes them after the response is sent.
 * Tracking must never break the request it observes.
 */
class Recorder
{
    /** @var array<class-string<\Illuminate\Database\Eloquent\Model>, array<int, array<string, mixed>>> */
    private array $buffer = [];

    /** @param array<string, mixed> $row */
    public function push(array $row): void
    {
        $this->buffer[EngagementEvent::class][] = $row;
    }

    /** @param array<string, mixed> $row */
    public function pushAppEvent(array $row): void
    {
        $this->buffer[AppEvent::class][] = $row;
    }

    public function flush(): void
    {
        $buffer = $this->buffer;
        $this->buffer = [];

        foreach ($buffer as $model => $rows) {
            try {
                $model::query()->insert($rows);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
