<?php

namespace App\Services\Analytics;

use App\Models\User;
use App\Models\UserAttribution;
use App\Services\Privacy\CookieConsentManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * First-touch marketing attribution (Phase 23): the UTM parameters and referrer of a
 * visitor's first visit, attached to their account when they register.
 *
 * Consent-aware: the first touch waits in the (server-side) session until the visitor
 * decides on cookies. With analytics accepted it moves into the `first_touch` cookie
 * (90 days, encrypted) and is saved on the account at registration; without, it is
 * dropped and the account's source stays unknown.
 */
class Attribution
{
    public const COOKIE = 'first_touch';

    public const SESSION_KEY = 'attribution.first_touch';

    private const COOKIE_DAYS = 90;

    private const SEARCH = ['google', 'bing', 'duckduckgo', 'yahoo', 'yandex', 'baidu', 'ecosia', 'brave'];

    private const SOCIAL = [
        'facebook.com' => 'facebook', 'fb.com' => 'facebook', 'instagram.com' => 'instagram', 't.co' => 'x', 'x.com' => 'x',
        'twitter.com' => 'x', 'linkedin.com' => 'linkedin', 'lnkd.in' => 'linkedin', 'youtube.com' => 'youtube',
        'pinterest.com' => 'pinterest', 'reddit.com' => 'reddit', 'threads.net' => 'threads', 'tiktok.com' => 'tiktok',
    ];

    public function __construct(private readonly CookieConsentManager $consent)
    {
        //
    }

    /**
     * Run on every page view (App\Http\Middleware\TrackVisit).
     */
    public function capture(Request $request): void
    {
        if (! $request->hasSession() || $request->cookie(self::COOKIE) !== null) {
            return;
        }

        $session = $request->session();

        if (! $session->has(self::SESSION_KEY)) {
            $session->put(self::SESSION_KEY, $this->fromRequest($request));
        }

        $choice = $this->consent->current($request);

        if ($choice === null) {
            return; // not decided yet: keep waiting in the session
        }

        if (in_array('analytics', $choice, true)) {
            Cookie::queue(Cookie::make(self::COOKIE, (string) json_encode($session->get(self::SESSION_KEY)), self::COOKIE_DAYS * 24 * 60, httpOnly: true, sameSite: 'lax'));
        } else {
            $session->forget(self::SESSION_KEY); // declined: nothing is kept
        }
    }

    /**
     * Saves the first touch on a new account (Registered listener), with analytics consent only.
     */
    public function attach(User $user, Request $request): ?UserAttribution
    {
        if (! $this->consent->allows($request, 'analytics')) {
            return null;
        }

        $data = json_decode((string) $request->cookie(self::COOKIE, ''), true);
        $data = is_array($data) ? $data : ($request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null);

        if (! is_array($data) || ! isset($data['source'], $data['medium'])) {
            return null;
        }

        $attribution = UserAttribution::query()->updateOrCreate(['user_id' => $user->id], [
            'source' => Str::limit((string) $data['source'], 100, ''),
            'medium' => Str::limit((string) $data['medium'], 100, ''),
            'campaign' => $this->clean($data['campaign'] ?? null),
            'term' => $this->clean($data['term'] ?? null),
            'content' => $this->clean($data['content'] ?? null),
            'referrer_host' => $this->clean($data['referrer'] ?? null, 190),
            'landing_path' => $this->clean($data['landing'] ?? null, 255),
            'first_seen_at' => isset($data['at']) ? now()->setTimestamp((int) $data['at']) : now(),
        ]);

        Cookie::queue(Cookie::forget(self::COOKIE));

        return $attribution;
    }

    /**
     * Source, medium and campaign of a request: UTM parameters first, else the referrer
     * (search engines → organic, social networks → social, other sites → referral), else direct.
     *
     * @return array{source: string, medium: string, campaign: string|null, term: string|null, content: string|null, referrer: string|null, landing: string, at: int}
     */
    public function fromRequest(Request $request): array
    {
        $utm = fn (string $key) => $this->clean($request->query("utm_{$key}"));
        $referrer = $this->referrerHost($request);
        $source = $utm('source');

        if ($source !== null) {
            $medium = $utm('medium') ?? 'referral';
        } elseif ($referrer !== null) {
            [$source, $medium] = $this->classify($referrer);
        } else {
            [$source, $medium] = ['direct', '(none)'];
        }

        return [
            'source' => Str::lower($source),
            'medium' => Str::lower($medium),
            'campaign' => $utm('campaign'),
            'term' => $utm('term'),
            'content' => $utm('content'),
            'referrer' => $referrer,
            'landing' => Str::limit('/'.ltrim($request->path(), '/'), 255, ''),
            'at' => now()->getTimestamp(),
        ];
    }

    /**
     * The referring site's host, without "www." / "m." — null for none or for our own site.
     */
    private function referrerHost(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer', ''), PHP_URL_HOST);

        if (! is_string($host) || $host === '' || Str::lower($host) === Str::lower($request->getHost())) {
            return null;
        }

        return (string) preg_replace('/^(www\d?|m|l|lm|mobile)\./', '', Str::lower($host));
    }

    /**
     * @return array{string, string} source, medium
     */
    private function classify(string $host): array
    {
        foreach (self::SOCIAL as $domain => $name) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return [$name, 'social'];
            }
        }

        foreach (self::SEARCH as $engine) {
            if (preg_match('/(^|\.)'.$engine.'\.[a-z.]+$/', $host) === 1) {
                return [$engine, 'organic'];
            }
        }

        return [$host, 'referral'];
    }

    private function clean(mixed $value, int $limit = 100): ?string
    {
        $value = is_string($value) ? trim(strip_tags($value)) : '';

        return $value === '' ? null : Str::limit($value, $limit, '');
    }
}
