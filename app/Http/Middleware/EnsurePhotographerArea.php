<?php

namespace App\Http\Middleware;

use App\Http\Responses\LoginResponse;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * `photographer.area` — the /account panel is for entrants. Staff without the
 * photographer role are sent to the admin (their profile lives there).
 */
class EnsurePhotographerArea
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->usesPhotographerPanel()) {
            return $request->header('X-Inertia')
                ? Inertia::location(LoginResponse::homeFor($user))
                : redirect()->to(LoginResponse::homeFor($user));
        }

        return $next($request);
    }
}
