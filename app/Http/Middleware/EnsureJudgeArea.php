<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `judge.area` — only judges (and super-admins) may enter /judge.
 */
class EnsureJudgeArea
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && ($user->isJudge() || $user->isSuperAdmin()), 403);

        return $next($request);
    }
}
