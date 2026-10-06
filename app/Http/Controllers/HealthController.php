<?php

namespace App\Http\Controllers;

use App\Services\Operations\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * GET /health for uptime monitors and load balancers (registered without the web
 * middleware: no session, no cookies). 200 = ok or degraded, 503 = a critical
 * dependency is down. The individual checks are shown only with HEALTH_TOKEN.
 */
class HealthController
{
    public function __invoke(Request $request, HealthCheck $health): JsonResponse
    {
        // Reused for a few seconds so polling cannot hammer the dependencies; computed
        // directly when the cache itself (Redis) is what is down.
        try {
            /** @var array{status: string, checks: array<string, mixed>, checkedAt: string} $result */
            $result = Cache::remember('operations:health', (int) config('operations.health.cache_seconds', 10), fn () => $health->run());
        } catch (Throwable) {
            $result = $health->run();
        }

        $token = (string) config('operations.health.token');
        $given = (string) ($request->header('X-Health-Token') ?? $request->query('token', ''));
        $detailed = $token !== '' && hash_equals($token, $given);

        return response()
            ->json($detailed ? $result : ['status' => $result['status']], $result['status'] === 'down' ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
