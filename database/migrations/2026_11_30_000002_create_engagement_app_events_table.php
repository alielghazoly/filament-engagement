<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function getConnection(): ?string
    {
        return config('engagement.connection');
    }

    public function up(): void
    {
        Schema::connection($this->getConnection())->create(config('engagement.app_events.table'), function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();              // makes re-sending safe
            $table->string('name', 64);
            $table->string('action', 20);                    // impression | click | dismiss | view | open ...
            $table->string('section', 40)->nullable();
            $table->string('content_type', 40)->nullable();
            $table->string('content_id', 64)->nullable();
            $table->string('campaign_id', 64)->nullable();
            $table->string('screen_name', 100)->nullable();
            $table->string('session_id', 64)->nullable();    // the app's own session
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_guard', 32)->nullable();
            $table->boolean('is_guest');
            $table->string('visitor_key', 100);
            $table->string('platform', 16)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->jsonb('properties')->nullable();
            $table->string('source', 191);                   // "api", or the operation that implied the event
            $table->uuid('request_id');
            $table->timestamp('occurred_at');                // when it happened on the device
            $table->timestamp('received_at');

            $table->index('occurred_at');
            $table->index(['content_type', 'content_id', 'action', 'occurred_at'], 'engagement_app_events_content_index');
            $table->index(['name', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
            $table->index(['campaign_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(config('engagement.app_events.table'));
    }
};
