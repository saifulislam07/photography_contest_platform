<?php

namespace App\Actions\Marketing;

use App\Enums\ReferralStatus;
use App\Mail\TemplateMail;
use App\Models\Ambassador;
use App\Models\Edition;
use App\Models\Referral;
use App\Models\User;
use App\Services\Marketing\PersonalCoupons;
use App\Services\Marketing\SelfReferralCheck;
use App\Settings\MarketingSettings;
use Illuminate\Support\Facades\Mail;

/**
 * A new account signed up through a referral link ("friend:CODE") or an ambassador page
 * ("ambassador:CODE"): records who brought them and, unless it looks like a
 * self-referral, gives them a personal welcome discount (friends: the configured
 * percentage; ambassador pages: the ambassador's own discount, if any).
 */
class StartReferral
{
    public function __construct(
        private readonly SelfReferralCheck $check,
        private readonly PersonalCoupons $coupons,
        private readonly MarketingSettings $settings,
    ) {
        //
    }

    public function handle(User $new, string $source, ?string $ipHash): ?Referral
    {
        [$kind, $code] = array_pad(explode(':', $source, 2), 2, '');
        $ambassador = null;

        if ($kind === 'ambassador') {
            $ambassador = Ambassador::query()->where('code', $code)->where('is_active', true)->with('user')->first();
            $referrer = $ambassador?->user;
            $percent = (int) $ambassador?->discount_percent;
        } else {
            $referrer = $this->settings->referrals_enabled ? User::query()->where('referral_code', $code)->first() : null;
            $percent = $this->settings->referred_discount_percent;
        }

        if ($referrer === null || $referrer->id === $new->id || Referral::query()->where('referred_id', $new->id)->exists()) {
            return null;
        }

        $edition = Edition::query()->find(current_edition()?->id);
        $blocked = $this->check->atSignup($referrer, $new, $ipHash);

        $referral = Referral::query()->create([
            'referrer_id' => $referrer->id,
            'referred_id' => $new->id,
            'ambassador_id' => $ambassador?->id,
            'edition_id' => $edition?->id,
            'status' => $blocked ? ReferralStatus::Blocked : ReferralStatus::Pending,
            'blocked_reason' => $blocked,
        ]);

        activity('marketing')->causedBy($new)->performedOn($referral)->event($blocked ? 'referral_blocked' : 'referral_started')
            ->withProperties(['referrer' => $referrer->id, 'ambassador' => $ambassador?->code, 'reason' => $blocked])
            ->log($blocked ? "Referral not counted: {$blocked}" : 'Signed up through a referral');

        if ($blocked === null && $edition !== null && $percent > 0) {
            $coupon = $this->coupons->create($new, $edition, $percent, 'WELCOME', 'Referral welcome discount');
            $referral->update(['discount_coupon_id' => $coupon->id]);

            Mail::to($new)->queue(new TemplateMail('referral.welcome', [
                'name' => $new->name,
                'referrer' => explode(' ', $referrer->name)[0],
                'percent' => (string) $percent,
                'code' => $coupon->code,
                'expires_on' => $coupon->ends_at?->copy()->setTimezone($edition->timezone)->format('j F Y') ?? '',
                'entries_url' => route('account.entries.create'),
            ]));
        }

        return $referral;
    }
}
