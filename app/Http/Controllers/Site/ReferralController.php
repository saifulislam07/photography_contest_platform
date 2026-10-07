<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Ambassador;
use App\Models\User;
use App\Services\Marketing\ReferralSource;
use App\Settings\MarketingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Referral links (/r/{code}) and ambassador pages (/a/{code}) — Phase 24. Both remember
 * where the visitor came from until they register; signed-in visitors are just sent on.
 */
class ReferralController extends Controller
{
    public function __construct(private readonly ReferralSource $source)
    {
        //
    }

    public function friend(Request $request, string $code, MarketingSettings $settings): RedirectResponse
    {
        $referrer = User::query()->where('referral_code', strtoupper($code))->first();

        if ($referrer === null || ! $settings->referrals_enabled || $request->user() !== null) {
            return redirect()->route('home');
        }

        $this->source->remember($request, 'friend:'.$referrer->referral_code);

        return redirect()->route('register')->with('status', __(':name invited you — create your account to get :percent% off your first entries.', [
            'name' => explode(' ', $referrer->name)[0],
            'percent' => $settings->referred_discount_percent,
        ]));
    }

    public function ambassador(Request $request, string $code): Response
    {
        $ambassador = Ambassador::query()->where('code', $code)->where('is_active', true)->with('user.profile')->first() ?? abort(404);

        if ($request->user() === null) {
            $this->source->remember($request, 'ambassador:'.$ambassador->code);
        }

        $name = $ambassador->user->profile->display_name ?? $ambassador->user->name;
        seo()->title(__(':name invites you', ['name' => $name]))->description($ambassador->headline ?: __('Enter the contest with :name.', ['name' => $name]))
            ->image($ambassador->photoUrl());

        return Inertia::render('Public/Ambassador', [
            'ambassador' => [
                'name' => $name,
                'country' => $ambassador->user->country ? (config('countries')[$ambassador->user->country] ?? null) : null,
                'headline' => $ambassador->headline,
                'quote' => $ambassador->quote,
                'photo' => $ambassador->photoUrl(),
                'discount' => $ambassador->discount_percent,
            ],
            'signedIn' => $request->user() !== null,
        ]);
    }
}
