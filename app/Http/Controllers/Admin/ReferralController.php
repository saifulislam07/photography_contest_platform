<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReferralStatus;
use App\Http\Controllers\Controller;
use App\Models\Referral;
use App\Settings\MarketingSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin → Marketing → Referrals (Phase 24): the programme's settings and every referral
 * with its status — including the ones refused as self-referrals, with the reason.
 */
class ReferralController extends Controller
{
    public function index(Request $request, MarketingSettings $settings): View
    {
        $status = ReferralStatus::tryFrom((string) $request->query('status'));

        return view('admin::marketing.referrals.index', [
            'settings' => $settings,
            'status' => $status,
            'counts' => Referral::query()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'referrals' => Referral::query()
                ->when($status, fn ($q, ReferralStatus $s) => $q->where('status', $s->value))
                ->with(['referrer:id,name,email', 'referred:id,name,email', 'ambassador:id,code', 'discountCoupon:id,code', 'rewardCoupon:id,code'])
                ->latest()->paginate(30)->withQueryString(),
        ]);
    }

    public function settings(Request $request, MarketingSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'referrals_enabled' => ['boolean'],
            'referred_discount_percent' => ['required', 'integer', 'between:1,50'],
            'referrer_reward_percent' => ['required', 'integer', 'between:1,100'],
            'reward_valid_days' => ['required', 'integer', 'between:7,730'],
        ]);

        $settings->fill([...$data, 'referrals_enabled' => $request->boolean('referrals_enabled')])->save();
        activity('marketing')->causedBy($request->user())->event('referral_settings_updated')->withProperties($data)->log('Referral settings changed');

        return back()->with('status', 'Referral settings saved.');
    }
}
