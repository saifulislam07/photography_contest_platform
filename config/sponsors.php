<?php

return [

    /*
    | Where impression and click counts are gathered before they land in the
    | sponsor_stats table:
    |  - "redis": a hash per day (cheap increments), moved to the database by the
    |    daily `sponsors:flush-stats` command;
    |  - "database": straight into sponsor_stats (no Redis; used by the tests).
    */
    'counter' => env('SPONSOR_COUNTER', 'redis'),

    'redis_connection' => env('SPONSOR_REDIS_CONNECTION', 'default'),

    // Parameters added to outbound sponsor links, so sponsors see the traffic in their analytics.
    'utm' => [
        'utm_source' => env('SPONSOR_UTM_SOURCE', 'photo-contest'),
        'utm_medium' => 'sponsorship',
    ],

    // Shared sponsor data is cached this long (seconds); admin changes clear it.
    'cache_seconds' => 600,
];
