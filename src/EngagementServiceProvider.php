<?php

namespace Uniparticle\FilamentEngagement;

use Anthropic\Client;
use Illuminate\Cache\RateLimiting\Limit;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Nuwave\Lighthouse\Events\BuildSchemaString;
use Nuwave\Lighthouse\Events\EndExecution;
use Nuwave\Lighthouse\Events\StartExecution;
use Uniparticle\FilamentEngagement\Ai\AiException;
use Uniparticle\FilamentEngagement\Ai\Analyst;
use Uniparticle\FilamentEngagement\Ai\ClaudeAnalyst;
use Uniparticle\FilamentEngagement\Ai\GeminiAnalyst;
use Uniparticle\FilamentEngagement\Ai\Providers;
use Uniparticle\FilamentEngagement\Ai\ReadOnlyRunner;
use Uniparticle\FilamentEngagement\Console\ApiKeyCommand;
use Uniparticle\FilamentEngagement\Console\PruneCommand;
use Uniparticle\FilamentEngagement\Console\RefreshSegmentsCommand;
use Uniparticle\FilamentEngagement\Console\SetupReaderCommand;
use Uniparticle\FilamentEngagement\Tracking\GraphQLTracker;
use Uniparticle\FilamentEngagement\Tracking\Recorder;
use Uniparticle\FilamentEngagement\Tracking\TrackApiRequest;
use Uniparticle\FilamentEngagement\Tracking\Visit;

class EngagementServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/engagement.php', 'engagement');

        $this->app->scoped(Recorder::class);
        $this->app->scoped(GraphQLTracker::class);

        $this->app->bind(Analyst::class, fn ($app) => match (Providers::name()) {
            Providers::GEMINI    => new GeminiAnalyst($app->make(ReadOnlyRunner::class)),
            Providers::ANTHROPIC => new ClaudeAnalyst(
                new Client(
                    apiKey: (string) config('engagement.ai.api_key'),
                    requestOptions: [
                        // the SDK leaves timeouts to the HTTP client
                        'transporter' => new HttpClient(['timeout' => (int) config('engagement.ai.request_timeout')]),
                        'maxRetries'  => 1,
                    ],
                ),
                $app->make(ReadOnlyRunner::class),
            ),
            default => throw new AiException(Providers::problem() ?? 'Unknown AI provider.'),
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'engagement');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->registerReaderConnection();

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/engagement.php' => config_path('engagement.php')], 'engagement-config');
            $this->commands([ApiKeyCommand::class, PruneCommand::class, RefreshSegmentsCommand::class, SetupReaderCommand::class]);

            $this->app->booted(function () {
                $schedule = $this->app->make(Schedule::class);
                $schedule->command('engagement:prune')->daily()->onOneServer();
                $schedule->command('engagement:refresh-segments')->dailyAt('03:00')->onOneServer();
            });
        }

        // registered even when collection is off, so apps are told to retry rather than getting a 404
        $this->registerCollectionMutation();
        $this->registerReportingApi();
        $this->registerManagementApi();

        if (config('engagement.enabled') && config('engagement.usage.enabled')) {
            $this->registerTracking();
        }
    }

    private function registerCollectionMutation(): void
    {
        if (! config('engagement.app_events.mutation.enabled')) {
            return;
        }

        Event::listen(BuildSchemaString::class, function (BuildSchemaString $event): string {
            $schema = (string) file_get_contents(__DIR__ . '/../graphql/events.graphql');

            // a schema that has no Mutation or Query type yet cannot extend it: define it instead
            foreach (['Mutation', 'Query'] as $type) {
                if (! preg_match("/^\\s*type\\s+{$type}\\b/m", $event->userSchema)) {
                    $schema = (string) preg_replace("/^extend type {$type}\\b/m", "type {$type}", $schema);
                }
            }

            return $schema;
        });
    }

    private function registerReportingApi(): void
    {
        if (! config('engagement.reports.enabled')) {
            return;
        }

        // by address, and counted before the key is checked, so guessing keys is limited too
        RateLimiter::for('engagement-reports', fn (Request $request) => Limit::perMinute(
            (int) config('engagement.reports.rate_limit_per_minute'),
        )->by((string) $request->ip())->response(fn (Request $request, array $headers) => response()->json(
            ['status_code' => 429, 'message' => 'Too many requests. Retry later.'],
            429,
            $headers,
        )));

        $this->loadRoutesFrom(__DIR__ . '/../routes/reports.php');
    }

    /** Segments, campaigns, push results and the app users' push preferences. */
    private function registerManagementApi(): void
    {
        // its keys and their rate limit belong to the reporting API
        if (! config('engagement.management_api.enabled') || ! config('engagement.reports.enabled')) {
            return;
        }

        RateLimiter::for('engagement-preferences', function (Request $request) {
            $user = Visit::user();

            return Limit::perMinute(60)->by($user === null ? 'guest:' . $request->ip() : "user:{$user[1]}:{$user[0]}");
        });

        $this->loadRoutesFrom(__DIR__ . '/../routes/management.php');
    }

    private function registerTracking(): void
    {
        if (config('engagement.graphql.enabled')) {
            Event::listen(StartExecution::class, function (StartExecution $event): void {
                $this->app->make(GraphQLTracker::class)->start($event);
            });
            Event::listen(EndExecution::class, function (EndExecution $event): void {
                $this->app->make(GraphQLTracker::class)->end($event);
            });
        }

        if (config('engagement.rest.enabled')) {
            $router = $this->app->make(Router::class);

            // first in the group, so calls rejected by auth or throttling are recorded too
            foreach (config('engagement.rest.middleware_groups') as $group) {
                $router->prependMiddlewareToGroup($group, TrackApiRequest::class);
            }
        }

        // write after the response has been sent, so tracking adds no latency
        $this->app->terminating(function () {
            $this->app->make(Recorder::class)->flush();
        });
    }

    /** Derive the AI reader connection from the analytics one, with the restricted credentials. */
    private function registerReaderConnection(): void
    {
        $name = config('engagement.ai.connection');
        $reader = config('engagement.ai.reader');

        if (! $reader['username'] || config("database.connections.{$name}") !== null) {
            return;
        }

        $base = config('engagement.connection') ?: config('database.default');
        $connection = (new ConfigurationUrlParser())->parseConfiguration(config("database.connections.{$base}", []));

        // a read replica, if configured, is where reporting queries belong
        $connection = array_merge($connection, $connection['read'] ?? []);
        unset($connection['read'], $connection['write'], $connection['url']);

        config(["database.connections.{$name}" => array_merge($connection, [
            'username' => $reader['username'],
            'password' => $reader['password'],
        ])]);
    }
}
