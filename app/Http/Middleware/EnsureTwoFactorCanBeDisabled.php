<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff and judges may not switch two-factor authentication off (it is mandatory
 * for their roles); photographers may. Attached to Fortify's two-factor.disable route.
 */
class EnsureTwoFactorCanBeDisabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_if($user instanceof User && $user->requiresTwoFactor(), 403, 'Two-factor authentication is required for your role.');

        return $next($request);
    }
}
