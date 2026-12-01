<?php

namespace Uniparticle\FilamentEngagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class EngagementEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'is_guest'    => 'boolean',
        'success'     => 'boolean',
        'occurred_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('engagement.table');
    }

    public function getConnectionName(): ?string
    {
        return config('engagement.connection');
    }

    public function user(): BelongsTo
    {
        // keep showing names of soft-deleted users
        return $this->belongsTo(config('engagement.users.model'), 'user_id')
            ->withoutGlobalScope(SoftDeletingScope::class);
    }

    /** The users table lives on the app connection, not necessarily the analytics one. */
    protected function newRelatedInstance($class)
    {
        $instance = new $class();

        return $instance->getConnectionName()
            ? $instance
            : $instance->setConnection(config('database.default'));
    }
}
