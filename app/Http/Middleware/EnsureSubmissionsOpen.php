<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `submissions.open` — the active edition must be in an entry phase
 * (early bird, regular or late).
 */
class EnsureSubmissionsOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(current_edition()?->acceptsSubmissions() ?? false, 403, __('Entries are not open at the moment.'));

        return $next($request);
    }
}
