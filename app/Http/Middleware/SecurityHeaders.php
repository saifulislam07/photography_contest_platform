<?php

namespace App\Http\Middleware;

use App\Services\Security\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Laravel\Horizon\Horizon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every response (global middleware, so error pages get them too).
 *
 * A fresh CSP nonce is generated before the request is handled; Vite tags, @routes,
 * Horizon and the inline scripts tagged with @nonce use it.
 */
class SecurityHeaders
{
    public function __construct(private readonly ContentSecurityPolicy $csp)
    {
        //
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.headers.enabled')) {
            return $next($request);
        }

        $nonce = config('security.csp.enabled') ? Vite::useCspNonce() : null;

        if ($nonce !== null) {
            Horizon::$nonceAttribute = ' nonce="'.$nonce.'"';
        }

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), browsing-topics=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && app()->isProduction() && ($maxAge = (int) config('security.headers.hsts_max_age')) > 0) {
            $headers->set('Strict-Transport-Security', 'max-age='.$maxAge
                .(config('security.headers.hsts_include_subdomains') ? '; includeSubDomains' : '')
                .(config('security.headers.hsts_preload') ? '; preload' : ''));
        }

        // Laravel's debug error page uses inline scripts; it is never shown in production.
        $debugError = config('app.debug') && $response->getStatusCode() >= 500;

        if ($nonce !== null && ! $debugError && ! $headers->has('Content-Security-Policy')) {
            $headers->set($this->csp->headerName(), $this->csp->build($request, $nonce));
        }

        return $response;
    }
}
