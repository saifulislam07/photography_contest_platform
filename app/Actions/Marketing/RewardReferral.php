<?php

namespace App\Actions\Marketing;

use App\Enums\ReferralStatus;
use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\Order;
use App\Models\Referral;
use App\Services\Marketing\PersonalCoupons;
use App\Services\Marketing\SelfReferralCheck;
use App\Settings\MarketingSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * A referred account paid its first order (OrderPaid): a friend referral earns the
 * referrer a personal reward coupon — unless the order was paid with the referrer's own
 * card or wallet; an ambassador sign-up is counted as paid on their dashboard. Free
 * orders (nothing charged) do not count. Runs once per referral.
 */
class RewardReferral
{
    public function __construct(
        private readonly SelfReferralCheck $check,
        private readonly PersonalCoupons $coupons,
        private readonly MarketingSettings $settings,
    ) {
        //
    }

    public function handle(Order $order): ?Referral
    {
        if ($order->total <= 0 || $order->paid_at === null) {
            return null;
        }

        return DB::transaction(function () use ($order) {
            $referral = Referral::query()->where('referred_id', $order->user_id)->where('status', ReferralStatus::Pending->value)
                ->whereNull('paid_order_id')->lockForUpdate()->first();

            if ($referral === null) {
                return null;
            }

            $referrer = $referral->referrer;
            $blocked = $this->check->atPayment($referrer, $order->loadMissing('payments'));

            if ($blocked !== null) {
                $referral->update(['status' => ReferralStatus::Blocked, 'blocked_reason' => $blocked, 'paid_order_id' => $order->id, 'paid_at' => $order->paid_at]);
                activity('marketing')->performedOn($referral)->event('referral_blocked')->withProperties(['reason' => $blocked, 'order' => $order->number])->log("Referral reward refused: {$blocked}");

                return $referral;
            }

            if ($referral->ambassador_id !== null) {
                $referral->update(['status' => ReferralStatus::Paid, 'paid_order_id' => $order->id, 'paid_at' => $order->paid_at]);

                return $referral;
            }

            $edition = Edition::query()->find(current_edition()?->id) ?? Edition::query()->find($order->edition_id);
            $coupon = $edition ? $this->coupons->create($referrer, $edition, $this->settings->referrer_reward_percent, 'THANKS', 'Referral reward') : null;

            $referral->update([
                'status' => ReferralStatus::Rewarded,
                'paid_order_id' => $order->id,
                'paid_at' => $order->paid_at,
                'reward_coupon_id' => $coupon?->id,
                'rewarded_at' => now(),
            ]);

            activity('marketing')->performedOn($referral)->event('referral_rewarded')
                ->withProperties(['referrer' => $referrer->id, 'order' => $order->number, 'coupon' => $coupon?->code])
                ->log('Referral reward given');

            if ($coupon !== null && $referrer->anonymized_at === null) {
                Mail::to($referrer)->queue(new TemplateMail('referral.rewarded', [
                    'name' => $referrer->name,
                    'friend' => explode(' ', $referral->referred->name)[0],
                    'percent' => (string) $coupon->value,
                    'code' => $coupon->code,
                    'expires_on' => $coupon->ends_at?->copy()->setTimezone($edition->timezone)->format('j F Y') ?? '',
                    'referrals_url' => route('account.referrals'),
                ]));
            }

            return $referral;
        });
    }
}
