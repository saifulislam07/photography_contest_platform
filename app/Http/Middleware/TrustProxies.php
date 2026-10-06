<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Trusted proxies from config/security.php (TRUSTED_PROXIES), read per request
 * because bootstrap/app.php runs before the configuration is loaded.
 */
class TrustProxies extends Middleware
{
    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $setting = trim((string) config('security.trusted_proxies'));

        return match (true) {
            $setting === '' => parent::proxies(),
            $setting === '*' => '*',
            $setting === 'cloudflare' => (array) config('security.cloudflare_ips', []),
            default => array_values(array_filter(array_map('trim', explode(',', $setting)))),
        };
    }
}
