<?php

namespace App\Services\Pricing;

use App\Data\PriceBreakdown;
use App\Models\Cart;
use App\Models\Edition;
use App\Models\User;
use App\Services\Entries\CartService;
use Carbon\CarbonImmutable;

/**
 * Prices a user's open cart right now (its chosen currency and coupon).
 * Phase 11's checkout uses the same entry point before locking the price.
 */
class CartPricing
{
    public function __construct(
        private readonly PriceCalculator $calculator,
        private readonly CurrencyResolver $currencies,
        private readonly CartService $carts,
    ) {
        //
    }

    public function price(User $user, Edition $edition, ?Cart $cart, ?string $couponCode = null): PriceBreakdown
    {
        return $this->calculator->calculate(
            edition: $edition,
            summary: $this->carts->summary($cart),
            user: $user,
            at: CarbonImmutable::now(),
            couponCode: $couponCode ?? $cart?->coupon_code,
            currency: $this->currencies->for($user, $edition, $cart),
        );
    }
}
