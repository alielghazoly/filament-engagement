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
        Schema::connection($this->getConnection())->create(config('engagement.table'), function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id');
            $table->string('channel', 10);                 // graphql | rest
            $table->string('type', 12);                    // query | mutation | subscription | GET | POST ...
            $table->string('name', 191);                   // GraphQL root field or route URI
            $table->string('operation_name', 191)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_guard', 32)->nullable();
            $table->boolean('is_guest');
            $table->string('visitor_key', 100);            // user:<guard>:<id> or guest:<hash>
            $table->boolean('success');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('error_category', 64)->nullable();
            $table->unsignedInteger('duration_ms');
            $table->string('platform', 32)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->timestamp('occurred_at');

            $table->index('occurred_at');
            $table->index(['name', 'occurred_at']);
            $table->index(['user_id', 'occurred_at']);
            $table->index(['visitor_key', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists(config('engagement.table'));
    }
};
