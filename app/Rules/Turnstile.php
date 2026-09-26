<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Validates a Cloudflare Turnstile token (`cf-turnstile-response`).
 * Always passes when services.turnstile.enabled is false.
 */
class Turnstile implements ValidationRule
{
    public function __construct(private readonly ?string $ip = null)
    {
        //
    }

    public static function enabled(): bool
    {
        return (bool) config('services.turnstile.enabled');
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::enabled()) {
            return;
        }

        if (! is_string($value) || $value === '') {
            $fail('Please complete the security check.');

            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post((string) config('services.turnstile.verify_url'), array_filter([
                'secret' => config('services.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => $this->ip,
            ]));
        } catch (Throwable $e) {
            Log::warning('Turnstile verification request failed', ['error' => $e->getMessage()]);
            $fail('The security check could not be verified. Please try again.');

            return;
        }

        if ($response->json('success') !== true) {
            $fail('The security check failed. Please try again.');
        }
    }
}
