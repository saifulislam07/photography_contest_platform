<?php

namespace App\Services\Privacy;

use App\Models\CookieConsent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Cookie consent: which optional cookie categories a visitor accepted.
 *
 * The choice lives in a plain (unencrypted, JS-readable) cookie, e.g.
 * `cookie_consent=v1.necessary.analytics`, so scripts can check it before
 * loading (resources/views/partials/analytics.blade.php). Every choice is also
 * recorded in cookie_consents as proof.
 */
class CookieConsentManager
{
    public const COOKIE = 'cookie_consent';

    /** Bump to ask everyone again (e.g. after adding a new tracker). */
    public const VERSION = 'v1';

    public const CATEGORIES = ['necessary', 'analytics', 'marketing'];

    /** Consent is asked again after this many days. */
    public const LIFETIME_DAYS = 365;

    /**
     * Accepted categories, or null when the visitor has not chosen (or chose
     * under an older version).
     *
     * @return list<string>|null
     */
    public function current(Request $request): ?array
    {
        $value = (string) $request->cookie(self::COOKIE, '');
        $parts = explode('.', $value);

        if (array_shift($parts) !== self::VERSION) {
            return null;
        }

        return array_values(array_intersect(self::CATEGORIES, $parts));
    }

    public function allows(Request $request, string $category): bool
    {
        return in_array($category, $this->current($request) ?? [], true);
    }

    /**
     * Store the choice (necessary is always on) and queue the cookie.
     *
     * @param  list<string>  $optional
     * @return list<string>
     */
    public function record(Request $request, array $optional, ?User $user): array
    {
        $categories = array_values(array_intersect(self::CATEGORIES, ['necessary', ...$optional]));

        CookieConsent::query()->create([
            'consent_id' => (string) Str::uuid(),
            'user_id' => $user?->id,
            'categories' => $categories,
            // Proof without keeping the raw address.
            'ip_hash' => $request->ip() ? hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')) : null,
            'user_agent' => Str::limit((string) $request->userAgent(), 490),
        ]);

        Cookie::queue(Cookie::make(
            self::COOKIE,
            implode('.', [self::VERSION, ...$categories]),
            self::LIFETIME_DAYS * 24 * 60,
            httpOnly: false,
            sameSite: 'lax',
        ));

        return $categories;
    }
}
