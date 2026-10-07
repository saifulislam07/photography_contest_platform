<?php

namespace App\Services\Marketing;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\User;
use App\Settings\MarketingSettings;
use Illuminate\Support\Str;

/**
 * Single-use percentage coupons that only their owner can use (Phase 24): the welcome
 * discount of a referred account and the referrer's reward. Coupons belong to an
 * edition, so they are made for the active one.
 */
class PersonalCoupons
{
    public function __construct(private readonly MarketingSettings $settings)
    {
        //
    }

    public function create(User $owner, Edition $edition, int $percent, string $prefix, string $description): Coupon
    {
        do {
            $code = $prefix.'-'.Str::upper(Str::random(6));
        } while (Coupon::query()->where('code', $code)->exists());

        $coupon = new Coupon([
            'code' => $code,
            'description' => $description,
            'type' => CouponType::Percent,
            'value' => max(1, min(100, $percent)),
            'max_uses' => 1,
            'max_uses_per_user' => 1,
            'ends_at' => now()->addDays(max(1, $this->settings->reward_valid_days)),
            'is_active' => true,
        ]);
        $coupon->edition_id = $edition->id;
        $coupon->user_id = $owner->id;
        $coupon->save();

        return $coupon;
    }
}
