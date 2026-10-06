<?php

/*
| HTTP security headers, Content-Security-Policy and trusted proxies (Phase 20).
| The policy itself is built per request by App\Services\Security\ContentSecurityPolicy;
| see docs/security-review.md.
*/

$list = fn (?string $value): array => array_values(array_filter(array_map('trim', explode(',', (string) $value))));

return [

    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),

        // Strict-Transport-Security, sent on HTTPS responses in production only. 0 = off.
        'hsts_max_age' => (int) env('HSTS_MAX_AGE', 31536000),
        'hsts_include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', false),
        'hsts_preload' => (bool) env('HSTS_PRELOAD', false),
    ],

    'csp' => [
        'enabled' => (bool) env('CSP_ENABLED', true),

        // true = browsers only report violations (Content-Security-Policy-Report-Only).
        'report_only' => (bool) env('CSP_REPORT_ONLY', false),

        // Where violations are reported. Empty: derived from the Sentry DSN (its security endpoint), if set.
        'report_uri' => env('CSP_REPORT_URI'),

        // DSN of the browser SDK; its ingest host is allowed in connect-src.
        'sentry_dsn' => env('VITE_SENTRY_DSN', env('SENTRY_LARAVEL_DSN')),

        // Hosts the payment redirect page posts its form to (form-action).
        'form_action' => [
            'https://sandbox.sslcommerz.com',
            'https://securepay.sslcommerz.com',
            ...$list(env('CSP_EXTRA_FORM_ACTION')),
        ],

        // Extra sources per directive, for a CDN or a third-party widget added later.
        'extra' => [
            'script-src' => $list(env('CSP_EXTRA_SCRIPT_SRC')),
            'connect-src' => $list(env('CSP_EXTRA_CONNECT_SRC')),
            'img-src' => $list(env('CSP_EXTRA_IMG_SRC')),
            'frame-src' => $list(env('CSP_EXTRA_FRAME_SRC')),
        ],
    ],

    /*
    | Proxies whose X-Forwarded-* headers are believed: "cloudflare" (the ranges below),
    | "*" (any — only when the app is reachable through the proxy alone), or a comma list
    | of IPs/CIDRs. Empty = none (Nginx's real_ip module already restored the client IP).
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    // https://www.cloudflare.com/ips/ — check before each season (docs/runbook.md).
    'cloudflare_ips' => [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ],

];
