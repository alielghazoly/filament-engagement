<?php

namespace Uniparticle\FilamentEngagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Something a user did with the app's content, sent by the app or implied by a backend call. */
class AppEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'properties'  => 'array',
        'is_guest'    => 'boolean',
        'occurred_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('engagement.app_events.table');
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
