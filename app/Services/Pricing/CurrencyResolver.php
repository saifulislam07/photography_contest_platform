<?php

namespace App\Services\Pricing;

use App\Data\Money;
use App\Models\Cart;
use App\Models\Edition;
use App\Models\User;

/**
 * Which currency an entrant pays in: BDT for Bangladesh (config/contest.php
 * country_currencies), the edition's default otherwise; the entrant's own choice
 * on the cart wins when the edition allows switching.
 */
class CurrencyResolver
{
    public function for(User $user, Edition $edition, ?Cart $cart = null): string
    {
        if ($cart?->currency && $this->canSwitch($edition) && in_array($cart->currency, $this->available(), true)) {
            return $cart->currency;
        }

        return $this->byCountry($user, $edition);
    }

    public function byCountry(User $user, Edition $edition): string
    {
        /** @var array<string, string> $map */
        $map = config('contest.country_currencies', []);
        $currency = $map[(string) $user->country] ?? $edition->default_currency;

        return in_array($currency, $this->available(), true) ? $currency : 'USD';
    }

    public function canSwitch(Edition $edition): bool
    {
        return $edition->settings->allowCurrencySwitch;
    }

    /**
     * @return list<string>
     */
    public function available(): array
    {
        /** @var list<string> $configured */
        $configured = config('contest.currencies', []);

        return array_values(array_intersect($configured, Money::currencies()));
    }
}
