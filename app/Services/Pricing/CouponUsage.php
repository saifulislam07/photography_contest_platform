<?php

namespace App\Services\Pricing;

use App\Models\Cart;
use App\Models\Coupon;
use App\Models\CouponReservation;
use App\Models\User;
use DateTimeInterface;

/**
 * Coupon uses = paid redemptions + reservations of pending checkouts that have
 * not expired. A cart's own reservation is excluded, so re-pricing the same
 * checkout does not block itself.
 */
class CouponUsage
{
    public function used(Coupon $coupon, DateTimeInterface $at, ?int $exceptCartId = null): int
    {
        return $coupon->redemptions()->count() + $this->reserved($coupon, $at, $exceptCartId);
    }

    public function usedBy(Coupon $coupon, User $user, DateTimeInterface $at, ?int $exceptCartId = null): int
    {
        return $coupon->redemptions()->where('user_id', $user->id)->count()
            + $this->reserved($coupon, $at, $exceptCartId, $user);
    }

    /**
     * Hold one use for a pending checkout (Phase 11 calls this; renewing is fine).
     */
    public function reserve(Coupon $coupon, Cart $cart, DateTimeInterface $until): CouponReservation
    {
        return CouponReservation::query()->updateOrCreate(
            ['coupon_id' => $coupon->id, 'cart_id' => $cart->id],
            ['user_id' => $cart->user_id, 'expires_at' => $until],
        );
    }

    public function release(Cart $cart): void
    {
        CouponReservation::query()->where('cart_id', $cart->id)->delete();
    }

    private function reserved(Coupon $coupon, DateTimeInterface $at, ?int $exceptCartId, ?User $user = null): int
    {
        return CouponReservation::query()
            ->where('coupon_id', $coupon->id)
            ->activeAt($at)
            ->when($exceptCartId !== null, fn ($query) => $query->where('cart_id', '!=', $exceptCartId))
            ->when($user !== null, fn ($query) => $query->where('user_id', $user?->id))
            ->count();
    }
}
