<?php

namespace Uniparticle\FilamentEngagement\GraphQL;

/** The values the apps may use in trackEvents, read from the catalog so they never drift apart. */
class AnalyticsLookupsQuery
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        $events = [];

        foreach ((array) config('engagement.catalog') as $name => $definition) {
            $content = $definition['content'] ?? null;

            $events[] = [
                'name'                => (string) $name,
                'section'             => (string) ($definition['section'] ?? ''),
                'action'              => (string) $definition['action'],
                'takes_content'       => $content !== null,
                'content_types'       => is_array($content) ? array_values($content) : [],
                'any_content_type'    => $content === '*',
                'content_id_required' => $content !== null && (bool) ($definition['required'] ?? false),
                'required_fields'     => array_values($definition['requires'] ?? []),
            ];
        }

        $types = collect($events)->pluck('content_types')->flatten()
            ->merge(array_keys((array) config('engagement.content_types')))
            ->unique()->sort()->values()->all();

        $column = fn (string $key) => collect($events)->pluck($key)->filter()->unique()->sort()->values()->all();
        $setting = fn (string $key) => (int) config("engagement.app_events.{$key}");

        return [
            'platforms'     => array_values((array) config('engagement.app_events.platforms')),
            'sections'      => $column('section'),
            'actions'       => $column('action'),
            'content_types' => $types,
            'events'        => $events,
            'limits'        => [
                'max_batch'          => $setting('max_batch'),
                'max_payload_kb'     => $setting('max_payload_kb'),
                'max_age_days'       => $setting('max_age_days'),
                'max_future_minutes' => $setting('max_future_minutes'),
                'max_properties'     => $setting('max_properties'),
            ],
            'allow_guests'  => (bool) config('engagement.app_events.allow_guests'),
        ];
    }
}
