<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;

/**
 * Counts failed logins per IP over a rolling hour, so the login form can demand
 * a Turnstile challenge after a few failures (separate from the hard throttle).
 */
class LoginFailureTracker
{
    private const TTL_SECONDS = 3600;

    public function record(?string $ip): void
    {
        $key = $this->key($ip);

        Cache::add($key, 0, self::TTL_SECONDS);
        Cache::increment($key);
    }

    public function clear(?string $ip): void
    {
        Cache::forget($this->key($ip));
    }

    public function count(?string $ip): int
    {
        return (int) Cache::get($this->key($ip), 0);
    }

    public function requiresChallenge(?string $ip): bool
    {
        return $this->count($ip) >= (int) config('services.turnstile.login_failures_threshold', 3);
    }

    private function key(?string $ip): string
    {
        return 'login-failures:'.($ip ?? 'unknown');
    }
}
