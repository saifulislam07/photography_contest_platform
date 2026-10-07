<?php

namespace App\Enums;

/**
 * pending (signed up, not paid yet) → rewarded (friend referral: first order paid, the
 * referrer got a coupon) or paid (ambassador sign-up: first order paid, counted on the
 * ambassador's dashboard); blocked when it looked like a self-referral (no coupons).
 */
enum ReferralStatus: string
{
    case Pending = 'pending';
    case Rewarded = 'rewarded';
    case Paid = 'paid';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Signed up',
            self::Rewarded => 'Paid — reward given',
            self::Paid => 'Paid',
            self::Blocked => 'Not eligible',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Rewarded, self::Paid => 'green',
            self::Blocked => 'gray',
        };
    }
}
