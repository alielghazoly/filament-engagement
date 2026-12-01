<?php

return [
    'enabled' => env('ENGAGEMENT_ENABLED', true),

    // Connection and table that hold the analytics data. Null = default connection (PostgreSQL).
    'connection' => env('ENGAGEMENT_DB_CONNECTION'),
    'table'      => 'engagement_events',

    // Events about content: sent by your apps with `trackEvents`, or implied by backend calls.
    'app_events' => [
        'table' => 'engagement_app_events',

        // Kept forever unless set. Separate from the usage log's retention_days.
        'retention_days' => env('ENGAGEMENT_APP_EVENT_RETENTION_DAYS'),

        // the GraphQL mutation `trackEvents`, added to your Lighthouse schema
        'mutation' => [
            'enabled'               => true,
            'rate_limit_per_minute' => 120, // calls per user, or per device for guests

            // calls from all guests behind one IP address; mobile networks share addresses. 0 = no limit
            'guest_ip_rate_limit_per_minute' => 1200,
        ],

        // false: only signed-in users may send events
        'allow_guests'       => true,
        'platforms'          => ['ios', 'android'],
        'max_batch'          => 100,
        'max_payload_kb'     => 256,
        'max_age_days'       => 30,  // apps may hold events while offline
        'max_future_minutes' => 10,  // tolerated device clock error
        'max_properties'     => 20,

        // a property key containing one of these is refused
        'forbidden_properties' => ['password', 'token', 'secret', 'otp', 'phone', 'email', 'national_id', 'card_number'],
    ],

    // Read-only reports over app events, for other systems. Access needs a key: engagement:api-key.
    'reports' => [
        'enabled'               => true,
        'path'                  => 'api/analytics/v1/reports',
        'keys_table'            => 'engagement_api_keys',
        'rate_limit_per_minute' => 120, // requests per IP address
        'default_days'          => 30,
        'max_days'              => 366,
        'max_per_page'          => 100,

        // actions that mean a visitor who saw something also engaged with it (engagement rate)
        'engagement_actions' => ['click', 'open', 'start', 'submit', 'share'],
    ],

    // Saved audiences, built from rules (implements Contracts\SegmentRule)
    'segments' => [
        'rules' => [
            'engagement' => \Uniparticle\FilamentEngagement\Segments\Rules\EngagementRule::class,
            'activity'   => \Uniparticle\FilamentEngagement\Segments\Rules\ActivityRule::class,
        ],
        'table'          => 'engagement_segments',
        'members_table'  => 'engagement_segment_users',
        'max_conditions' => 20,
    ],

    // Targeted pushes to segments
    'push' => [
        // A class implementing Uniparticle\FilamentEngagement\Contracts\PushChannel. Null = no campaigns.
        'channel'           => null,
        'max_recipients'    => 10000,
        'campaigns_table'   => 'engagement_campaigns',
        'deliveries_table'  => 'engagement_push_deliveries',
        'preferences_table' => 'engagement_push_preferences',

        // where signed-in users read and change what they receive
        'preferences_path' => 'api/analytics/v1/push-preferences',
    ],

    // Segment and campaign endpoints, for holders of an API key
    'management_api' => [
        'enabled' => true,
        'path'    => 'api/analytics/v1',
    ],

    // Figures from your own records, served under the reporting API:
    // 'payments' => PaymentsReport::class   (implements Contracts\BusinessReport)
    'business' => [],

    // The events apps may send. content: null (none), '*' (any type) or a list of types.
    'catalog' => [
        'screen_view' => ['section' => 'screens', 'action' => 'view', 'content' => '*', 'requires' => ['screen_name']],
    ],

    // Optional per content type: 'stored_as' renames it, 'client_id' translates a per-user row id.
    'content_types' => [],

    // GraphQL root fields that load one item. Recorded as "content_opened" when they succeed and return data.
    // 'viewNews' => ['content_type' => 'news', 'argument' => 'id']   (argument may be a dot path: 'content.id')
    'track' => [],

    // What an admin can build an audience from. See the README.
    'audiences' => [],

    'notifications' => [
        // A class implementing Uniparticle\FilamentEngagement\Contracts\NotificationSender
        'sender'         => null,
        'max_recipients' => 10000,
    ],

    // The usage log: one row for every GraphQL and REST call (who called what), with the pages built on it.
    // Off: only the events your apps send are kept, and "content_opened" is not recorded either.
    'usage' => [
        'enabled' => env('ENGAGEMENT_TRACK_USAGE', true),
    ],

    'graphql' => [
        'enabled' => true,
        // Root field names to skip, wildcards allowed: ['health*']
        'ignore' => [],
        // Max root fields recorded per operation (guards against alias flooding)
        'max_fields' => 25,
    ],

    'rest' => [
        'enabled'           => true,
        'middleware_groups' => ['api'],
        // Route URI patterns to skip: ['api/health*']
        'ignore' => [],
    ],

    // Guards checked, in order, to find the visiting user. No match = guest.
    // Comma separated in the environment. The first one that knows the caller wins.
    'guards' => array_values(array_filter(explode(',', (string) env('ENGAGEMENT_GUARDS', 'api')))),

    // Optional request headers sent by your apps
    'headers' => [
        'platform'    => 'X-Platform',
        'app_version' => 'X-App-Version',
        'device'      => 'X-Device-Id',
    ],

    // Rows older than this are removed daily by engagement:prune. Null keeps everything.
    'retention_days' => env('ENGAGEMENT_RETENTION_DAYS', 180),

    // Used only to show names in the dashboard. Names are never sent to the LLM.
    'users' => [
        'model'          => env('ENGAGEMENT_USER_MODEL', 'App\\Models\\User'),
        'name_attribute' => 'name',
        // extra columns for the audience list: ['phone' => 'Phone']
        'columns' => [],
        // relation that proves a user can receive a push, for example 'deviceTokens'
        'reachable' => null,
        // A class implementing Uniparticle\FilamentEngagement\Contracts\UserDirectory, for
        // community and unit filters and names in the user reports
        'directory' => null,
    ],

    'ai' => [
        'enabled' => env('ENGAGEMENT_AI_ENABLED', true),
        // 'anthropic' (Claude) or 'gemini'. Left empty, a model name starting with "gemini" selects Gemini.
        'provider' => env('ENGAGEMENT_AI_PROVIDER'),
        // Left empty: claude-opus-5-5, or gemini-3.1-flash-lite for Gemini
        'model'    => env('ENGAGEMENT_AI_MODEL'),
        // How hard the model thinks: low, medium or high (Gemini also minimal). Empty sends nothing,
        // for models without this option.
        'effort'   => env('ENGAGEMENT_AI_EFFORT', 'medium'),

        // The Anthropic API key
        'api_key'  => env('ANTHROPIC_API_KEY'),
        'gemini'   => [
            'api_key'  => env('GEMINI_API_KEY'),
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ],

        // A connection that logs in as a database user able to read ONLY the analytics table.
        // When the reader credentials below are set, the connection is created automatically.
        'connection' => env('ENGAGEMENT_AI_DB_CONNECTION', 'engagement_reader'),
        'reader'     => [
            'username' => env('ENGAGEMENT_READER_USERNAME'),
            'password' => env('ENGAGEMENT_READER_PASSWORD'),
        ],

        'max_rows'             => 200,
        'statement_timeout_ms' => 5000,
        'max_steps'            => 6,
        'request_timeout'      => 60,
        'questions_per_minute' => 10,
    ],
];
