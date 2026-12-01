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
        $schema = Schema::connection($this->getConnection());

        $schema->create(config('engagement.segments.table'), function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->jsonb('definition');
            $table->unsignedInteger('size')->default(0);
            $table->timestamp('refreshed_at')->nullable();
            $table->string('created_by', 150);
            $table->timestamps();
        });

        // who was in the segment at its last refresh
        $schema->create(config('engagement.segments.members_table'), function (Blueprint $table) {
            $table->foreignId('segment_id')->constrained(config('engagement.segments.table'))->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->primary(['segment_id', 'user_id']);
        });

        $schema->create(config('engagement.push.campaigns_table'), function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();             // the campaign ID
            $table->string('name', 100);
            $table->unsignedBigInteger('segment_id')->nullable(); // the segment may be deleted later
            $table->string('segment_name', 100);
            $table->jsonb('segment_definition');              // the audience as it was defined when sent
            $table->jsonb('message');
            $table->string('notification_id', 64)->nullable()->unique();
            $table->unsignedInteger('selected')->default(0);
            $table->unsignedInteger('eligible')->default(0);
            $table->jsonb('excluded')->nullable();
            $table->string('created_by', 150);
            $table->timestamp('created_at');
        });

        // what the push service answered for each device; the device token is never stored
        $schema->create(config('engagement.push.deliveries_table'), function (Blueprint $table) {
            $table->id();
            $table->string('notification_id', 64);
            $table->unsignedBigInteger('user_id')->nullable(); // null for a broadcast to a topic
            $table->string('platform', 16)->nullable();
            $table->boolean('is_broadcast')->default(false);
            $table->boolean('accepted');
            $table->string('error', 64)->nullable();
            $table->timestamp('sent_at');

            $table->index(['notification_id', 'platform']);
            $table->index(['sent_at', 'notification_id']);
            $table->index('user_id');
        });

        $schema->create(config('engagement.push.preferences_table'), function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->primary();
            $table->boolean('marketing')->default(true);
            $table->boolean('device_permission')->nullable();   // reported by the app; null = not reported
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        foreach (['push.preferences_table', 'push.deliveries_table', 'push.campaigns_table', 'segments.members_table', 'segments.table'] as $table) {
            Schema::connection($this->getConnection())->dropIfExists(config("engagement.{$table}"));
        }
    }
};
