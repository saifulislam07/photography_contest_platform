<?php

namespace App\Http\Middleware;

use App\Rules\Turnstile;
use App\Services\Auth\LoginFailureTracker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a valid Turnstile token on the request.
 *
 * Usage: `turnstile` (always) or `turnstile:after-failures` (only once the IP
 * has reached the failed-login threshold — used on the login form).
 */
class VerifyTurnstile
{
    public function __construct(private readonly LoginFailureTracker $failures)
    {
        //
    }

    public function handle(Request $request, Closure $next, string $mode = 'always'): Response
    {
        if (! Turnstile::enabled()) {
            return $next($request);
        }

        if ($mode === 'after-failures' && ! $this->failures->requiresChallenge($request->ip())) {
            return $next($request);
        }

        Validator::make(
            $request->only('cf-turnstile-response'),
            // `required` matters: without it a request that simply omits the token skips the rule.
            ['cf-turnstile-response' => ['required', new Turnstile($request->ip())]],
            ['cf-turnstile-response.required' => 'Please complete the security check.'],
            ['cf-turnstile-response' => 'security check'],
        )->validate();

        return $next($request);
    }
}
