<?php

namespace Uniparticle\FilamentEngagement\Models;

use Illuminate\Database\Eloquent\Model;

/** A saved description of an audience, with the users who matched it at the last refresh. */
class Segment extends Model
{
    protected $guarded = [];

    protected $casts = [
        'definition'   => 'array',
        'size'         => 'integer',
        'refreshed_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('engagement.segments.table');
    }

    public function getConnectionName(): ?string
    {
        return config('engagement.connection');
    }
}
