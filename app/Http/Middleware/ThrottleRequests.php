<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests as Middleware;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel keys a plain `throttle:N,M` limit by the user (or IP) only, so every route with
 * such a limit shares one counter: saving entries and adding them to the cart used up the
 * checkout's 10/minute, and the sponsor impression beacon on every page view counted
 * against the payment gateway's return URL (found by the Phase 20 load test).
 *
 * Here each plain limit gets its own counter per route. Named limiters
 * (`throttle:uploads`) already have their own keys and are passed through unchanged.
 */
class ThrottleRequests extends Middleware
{
    /**
     * @param  Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int  $decayMinutes
     * @param  string  $prefix
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = ''): Response
    {
        if (is_string($maxAttempts) && func_num_args() === 3 && $this->limiter->limiter($maxAttempts) !== null) {
            return parent::handle($request, $next, $maxAttempts);
        }

        if ($prefix === '') {
            $prefix = 'route:'.($request->route()?->getName() ?? $request->route()?->uri() ?? $request->path()).'|';
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
