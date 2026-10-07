<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Referral programme (Phase 24), Admin → Marketing → Referrals.
 */
class MarketingSettings extends Settings
{
    public bool $referrals_enabled;

    /** Percent off the first order of someone who signed up through a friend's link. */
    public int $referred_discount_percent;

    /** Percent off for the friend, once that first order is paid. */
    public int $referrer_reward_percent;

    /** Days the personal coupons stay valid. */
    public int $reward_valid_days;

    public static function group(): string
    {
        return 'marketing';
    }
}
