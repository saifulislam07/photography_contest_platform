<?php

namespace App\Http\Middleware;

use App\Services\Analytics\Attribution;
use App\Services\Analytics\VisitorCounter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public page views (Phase 23): counts the day's unique visitors and captures the
 * first-touch attribution (consent-aware, see App\Services\Analytics\Attribution).
 * Staff, judge and sponsor areas and non-page requests are not counted.
 */
class TrackVisit
{
    private const SKIP = ['admin', 'admin/*', 'judge', 'judge/*', 'sponsor', 'sponsor/*', 'horizon*', 'health', 'up', 'go/*', 'payments/*', 'webhooks/*', 'storage/*', 'media/*', 'og/*', '_*'];

    public function __construct(
        private readonly VisitorCounter $visitors,
        private readonly Attribution $attribution,
    ) {
        //
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $response->getStatusCode() < 400 && ! $request->is(self::SKIP) && ! $request->expectsJson()) {
            $this->visitors->record($request);
            $this->attribution->capture($request);
        }

        return $response;
    }
}
