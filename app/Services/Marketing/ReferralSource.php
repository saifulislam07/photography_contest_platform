<?php

namespace App\Services\Marketing;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Which referral link or ambassador page a visitor came through ("friend:CODE" or
 * "ambassador:CODE"), until they register (Phase 24). Kept in the session and in the
 * encrypted `referral` cookie (config marketing.referral_cookie_days) — set only after
 * someone opened such a link, to give them the discount it promised.
 */
class ReferralSource
{
    public const COOKIE = 'referral';

    public const SESSION_KEY = 'referral.source';

    public function remember(Request $request, string $source): void
    {
        $request->session()->put(self::SESSION_KEY, $source);
        Cookie::queue(Cookie::make(self::COOKIE, $source, (int) config('marketing.referral_cookie_days', 30) * 24 * 60, httpOnly: true, sameSite: 'lax'));
    }

    public function get(Request $request): ?string
    {
        $source = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        $source ??= $request->cookie(self::COOKIE);

        return is_string($source) && preg_match('/^(friend|ambassador):[A-Za-z0-9-]{3,40}$/', $source) === 1 ? $source : null;
    }

    public function forget(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }

        Cookie::queue(Cookie::forget(self::COOKIE));
    }
}
