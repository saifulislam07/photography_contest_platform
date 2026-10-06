<?php

/*
| Operations (Phase 20): alerts, the /health endpoint and the scheduler heartbeat.
| Runbook: docs/runbook.md.
*/

$production = env('APP_ENV') === 'production';

return [

    // Who hears about Horizon long waits, failed backups and similar alerts.
    'alert_email' => env('OPS_ALERT_EMAIL'),
    'slack_webhook_url' => env('OPS_SLACK_WEBHOOK_URL'),

    // Staging only: the k6 machine's IP skips per-IP sign-up/login limits (App\Support\LoadTestTraffic).
    'loadtest_exempt_ips' => env('LOADTEST_EXEMPT_IPS'),

    'health' => [
        // /health shows the individual checks only with this token (header X-Health-Token or ?token=).
        'token' => env('HEALTH_TOKEN'),

        // Seconds a computed result is reused (uptime monitors poll every minute).
        'cache_seconds' => 10,

        // Queues whose lag is measured; the limits are Horizon's long-wait thresholds (config/horizon.php `waits`).
        'queue_connection' => 'redis',
        'queues' => ['default', 'media', 'mail', 'payments', 'exports'],

        // Optional checks: off locally where Horizon and the scheduler usually do not run.
        'storage' => (bool) env('HEALTH_CHECK_STORAGE', true),
        'storage_probe_seconds' => 300,
        'horizon' => (bool) env('HEALTH_CHECK_HORIZON', $production),
        'scheduler' => (bool) env('HEALTH_CHECK_SCHEDULER', $production),
    ],

];
