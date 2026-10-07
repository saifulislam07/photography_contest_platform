<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Services\CmsNavigation;
use App\Services\Gallery\WinnersGallery;
use App\Services\Impersonation;
use App\Services\Operations\SiteBanner;
use App\Services\Privacy\CookieConsentManager;
use App\Services\Sponsors\SponsorDirectory;
use App\Services\UiTranslations;
use App\Services\Voting\VotingGallery;
use App\Settings\BrandingSettings;
use App\Settings\GeneralSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => fn () => [
                'name' => app(GeneralSettings::class)->site_name,
                'tagline' => app(GeneralSettings::class)->tagline,
                'logoUrl' => app(BrandingSettings::class)->logoUrl(),
                'socialLinks' => app(GeneralSettings::class)->socialLinks(),
            ],
            'auth' => [
                // The judging area gets the bare minimum (blind contract: no email or country keys there).
                'user' => fn () => $request->routeIs('judge.*') ? $request->user()?->only('id', 'name') : $request->user()?->only('id', 'name', 'email', 'country'),
                'isStaff' => fn () => (bool) $request->user()?->isStaff(),
                'isJudge' => fn () => (bool) $request->user()?->isJudge(),
                // Only entrants get the /account photographer panel.
                'isPhotographer' => fn () => (bool) $request->user()?->usesPhotographerPanel(),
                // Ambassadors get their dashboard in the photographer panel (Phase 24).
                'isAmbassador' => fn () => (bool) $request->user()?->hasRole(Role::Ambassador->value),
            ],
            // Staff browsing as this user (shown as a banner with a way back).
            'impersonation' => fn () => ($impersonator = app(Impersonation::class)->impersonator()) ? [
                'by' => $impersonator->name,
                'stopUrl' => route('impersonation.stop'),
            ] : null,
            // Accepted cookie categories, or null while the visitor has not chosen (shows the banner).
            'cookieConsent' => fn () => app(CookieConsentManager::class)->current($request),
            'turnstile' => [
                'enabled' => (bool) config('services.turnstile.enabled'),
                'siteKey' => config('services.turnstile.site_key'),
            ],
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
            ],
            // Active edition, its phase and the next phase change (ISO UTC + the edition timezone).
            'edition' => fn () => current_edition()?->toArray(),
            // Resolved after the controller ran, so seo()->title(...) calls are included.
            'seo' => fn () => seo()->resolve()->toArray(),
            'locale' => fn () => app()->getLocale(),
            // Sent once per locale and kept by the client across visits (Phase 20: smaller responses).
            'locales' => Inertia::once(fn () => config('contest.locales')),
            'translations' => Inertia::once(fn () => app(UiTranslations::class)->for(app()->getLocale()))
                ->as('translations-'.app()->getLocale()),
            'footerPages' => fn () => app(CmsNavigation::class)->footerPages(),
            // Visible sponsors of the active edition with their placements (Phase 19).
            'sponsors' => fn () => app(SponsorDirectory::class)->shared(),
            // A published edition exists: the menu links the winners gallery (Phase 21).
            'galleryPublished' => fn () => app(WinnersGallery::class)->hasWinners(),
            // A People's Choice vote is open: the menu and home page link it (Phase 22).
            'peoplesChoice' => fn () => app(VotingGallery::class)->navLink(),
            // Site-wide notice from Settings → Operations (Phase 20), e.g. during a gateway outage.
            'siteBanner' => fn () => app(SiteBanner::class)->current(),
        ];
    }
}
