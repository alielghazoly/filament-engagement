<?php

namespace Uniparticle\FilamentEngagement\Push;

use RuntimeException;

/** A campaign that must not be sent; the message says why. */
class CampaignException extends RuntimeException
{
    public const DUPLICATE = 409;

    public const REFUSED = 422;

    public function __construct(string $message, public readonly int $status = self::REFUSED, public readonly string $field = 'segment_id')
    {
        parent::__construct($message);
    }
}
