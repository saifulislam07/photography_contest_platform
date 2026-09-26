<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `two-factor.required` — staff and judges must confirm 2FA before using
 * their areas; they are sent to the setup page until they do.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->requiresTwoFactor() && ! $user->hasConfirmedTwoFactor()) {
            if ($request->expectsJson()) {
                abort(403, 'Two-factor authentication must be enabled.');
            }

            return redirect()->guest(route('two-factor.setup'));
        }

        return $next($request);
    }
}
