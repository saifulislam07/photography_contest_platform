<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the request locale from (in order) ?lang=, the session, the browser's
 * Accept-Language header, then the default — limited to enabled locales.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var array<string, string> $enabled */
        $enabled = config('contest.locales');
        $codes = array_keys($enabled);

        $query = $request->query('lang');

        if (is_string($query) && in_array($query, $codes, true)) {
            $request->session()->put('locale', $query);
        }

        $locale = $request->session()->get('locale');

        if (! is_string($locale) || ! in_array($locale, $codes, true)) {
            $locale = $request->getPreferredLanguage($codes) ?? config('app.locale');
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
