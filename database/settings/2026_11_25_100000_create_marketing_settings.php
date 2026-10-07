<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Referrals (Phase 24): the new account's discount and the referrer's reward, both personal coupons.
        $this->migrator->add('marketing.referrals_enabled', true);
        $this->migrator->add('marketing.referred_discount_percent', 10);
        $this->migrator->add('marketing.referrer_reward_percent', 20);
        $this->migrator->add('marketing.reward_valid_days', 365);
    }
};
