<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Per-IP sign-up and login limits would stop a load test from one k6 machine after a few
 * requests. On staging (never production) the IPs in LOADTEST_EXEMPT_IPS skip those
 * per-IP limits; per-account limits still apply. See tests/load/README.md.
 */
class LoadTestTraffic
{
    public static function isExempt(Request $request): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        $ips = array_filter(array_map('trim', explode(',', (string) config('operations.loadtest_exempt_ips'))));

        return $ips !== [] && in_array($request->ip(), $ips, true);
    }
}
