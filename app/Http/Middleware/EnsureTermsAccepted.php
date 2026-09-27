<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TermsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `terms.accepted` — sends users to accept newly published terms (or terms they
 * never accepted, e.g. after Google sign-up) before they can use the user panel.
 */
class EnsureTermsAccepted
{
    public function __construct(private readonly TermsService $terms)
    {
        //
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $this->terms->pendingFor($user)->isNotEmpty()) {
            if ($request->expectsJson()) {
                abort(409, 'Please accept the updated terms first.');
            }

            return redirect()->guest(route('account.terms'));
        }

        return $next($request);
    }
}
