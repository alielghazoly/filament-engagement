<?php

namespace Uniparticle\FilamentEngagement\Ai;

use RuntimeException;
use Throwable;

/** The AI service could not be used. The first message is safe to show in the dashboard. */
class AiException extends RuntimeException
{
    public function __construct(public readonly string $userMessage, string $detail = '', ?Throwable $previous = null)
    {
        parent::__construct(trim($userMessage . ' ' . $detail), 0, $previous);
    }
}
