<?php

namespace Uniparticle\FilamentEngagement\Models;

use Illuminate\Database\Eloquent\Model;

/** One targeted push: who it was meant for, what was said, and the notification it created. */
class Campaign extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'segment_definition' => 'array',
        'message'            => 'array',
        'excluded'           => 'array',
        'selected'           => 'integer',
        'eligible'           => 'integer',
    ];

    public function getTable(): string
    {
        return config('engagement.push.campaigns_table');
    }

    public function getConnectionName(): ?string
    {
        return config('engagement.connection');
    }
}
