<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `sponsor.area` — only sponsor-viewer logins linked to a sponsor may enter /sponsor.
 */
class EnsureSponsorArea
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isSponsorViewer() && $user->can('sponsors.view-own-report'), 403);

        return $next($request);
    }
}
