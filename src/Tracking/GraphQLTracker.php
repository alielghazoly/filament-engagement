<?php

namespace Uniparticle\FilamentEngagement\Tracking;

use Illuminate\Support\Str;
use Nuwave\Lighthouse\Events\EndExecution;
use Nuwave\Lighthouse\Events\StartExecution;
use Throwable;
use Uniparticle\FilamentEngagement\GraphQL\TrackEvents;

/** Records one event per GraphQL root field, listening to Lighthouse. */
class GraphQLTracker
{
    /** @var array<int, array<string, mixed>|null> */
    private array $running = [];

    public function __construct(
        private Recorder $recorder,
        private OperationInspector $inspector,
        private ContentOpens $opens,
    ) {}

    public function start(StartExecution $event): void
    {
        $frame = null;

        try {
            $operation = $this->inspector->inspect($event->query, $event->operationName);
            $root = match ($operation['type'] ?? null) {
                'query'        => $event->schema->getQueryType(),
                'mutation'     => $event->schema->getMutationType(),
                'subscription' => $event->schema->getSubscriptionType(),
                default        => null,
            };

            if ($operation !== null && $root !== null) {
                // only fields that exist in the schema: clients cannot invent names
                $known = $root->getFields();
                $fields = array_filter(
                    $operation['fields'],
                    fn (array $field) => isset($known[$field['name']])
                        // sending events is not something the user did
                        && $field['name'] !== TrackEvents::NAME
                        && ! Str::is(config('engagement.graphql.ignore'), $field['name']),
                );

                $frame = [
                    'type'          => $operation['type'],
                    'operationName' => $operation['operationName'],
                    'fields'        => array_slice($fields, 0, config('engagement.graphql.max_fields')),
                    'request'       => $event->context->request(),
                    'variables'     => $event->variables ?? [],
                    // read now: a logout mutation has no user once it finishes
                    'user'          => Visit::user(),
                    'startedAt'     => hrtime(true),
                ];
            }
        } catch (Throwable $e) {
            report($e);
        }

        $this->running[] = $frame;
    }

    public function end(EndExecution $event): void
    {
        $frame = array_pop($this->running);

        if ($frame === null || $frame['fields'] === []) {
            return;
        }

        try {
            $duration = (int) round((hrtime(true) - $frame['startedAt']) / 1_000_000);
            $visit = Visit::attributes($frame['request'], $frame['user'] ?? Visit::user());

            // errors carry the response key as the first path segment; without a path the whole operation failed
            $failed = [];
            $global = null;
            foreach ($event->result->errors as $error) {
                $category = Str::limit((string) $error->getCategory(), 64, '');
                $key = $error->getPath()[0] ?? null;

                if ($key === null) {
                    $global ??= $category;
                } else {
                    $failed[$key] ??= $category;
                }
            }

            foreach ($frame['fields'] as $field) {
                $category = $failed[$field['key']] ?? $global;

                $this->recorder->push($visit + [
                    'channel'        => 'graphql',
                    'type'           => $frame['type'],
                    'name'           => Str::limit($field['name'], 191, ''),
                    'operation_name' => $frame['operationName'] === null ? null : Str::limit($frame['operationName'], 191, ''),
                    'success'        => $category === null,
                    'status_code'    => null,
                    'error_category' => $category,
                    'duration_ms'    => $duration,
                ]);

                // an item counts as opened only if the client actually got it
                if ($category === null && ($event->result->data[$field['key']] ?? null) !== null) {
                    $this->opens->fromOperation($field['name'], $field['node'], $frame['variables'], $visit);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
