<?php

namespace App\Actions\Orders;

use App\Actions\Entries\EntryRules;
use App\Data\EntryData;
use App\Data\PriceLine;
use App\Enums\CartStatus;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\GuardianConsent;
use App\Models\Order;
use App\Models\User;
use App\Services\Entries\AgePolicy;
use App\Services\Payments\OrderNumbers;
use App\Services\Pricing\CartPricing;
use App\Services\Pricing\CouponUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the open cart into a pending order: re-validates every entry, prices the
 * cart again, locks that price into the order, holds the coupon and the entries
 * (pending_payment) until the order expires. A zero total is completed right
 * away through the normal completion path; otherwise the caller hands the order
 * to a gateway.
 */
class Checkout
{
    public function __construct(
        private readonly EntryRules $rules,
        private readonly CartPricing $pricing,
        private readonly CouponUsage $couponUsage,
        private readonly OrderNumbers $numbers,
        private readonly ReleaseOrder $release,
        private readonly CompleteOrder $complete,
        private readonly AgePolicy $age,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Edition $edition): Order
    {
        $this->ensureGuardianConsent($user, $edition);

        $order = DB::transaction(function () use ($user, $edition) {
            // Serialise checkouts of this user (two tabs, double clicks).
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $cart = Cart::query()
                ->where('user_id', $user->id)
                ->where('edition_id', $edition->id)
                ->where('status', CartStatus::Open)
                ->lockForUpdate()
                ->first();

            if ($cart === null || ! $cart->items()->exists()) {
                throw ValidationException::withMessages(['cart' => __('Your cart is empty.')]);
            }

            // A new checkout replaces an unfinished one for the same cart.
            Order::query()->where('cart_id', $cart->id)->where('status', OrderStatus::Pending)->get()
                ->each(fn (Order $pending) => $this->release->handle($pending, OrderStatus::Cancelled));

            $entries = Entry::query()
                ->whereIn('id', $cart->items()->pluck('entry_id'))
                ->with('category', 'images')
                ->get();

            foreach ($entries as $entry) {
                if ($entry->status !== EntryStatus::InCart || ! $entry->isOwnedBy($user)) {
                    throw ValidationException::withMessages(['cart' => __('Your cart changed. Please review it and try again.')]);
                }

                $this->rules->handle($user, $entry->category, EntryData::fromEntry($entry), $entry, complete: true);
            }

            $price = $this->pricing->price($user, $edition, $cart);

            if (! $price->isPayable()) {
                throw ValidationException::withMessages(['cart' => $price->warnings[0] ?? __('This cart cannot be paid right now.')]);
            }

            if ($price->couponRejection !== null) {
                throw ValidationException::withMessages(['code' => $price->couponRejection['message']]);
            }

            $order = new Order;
            $order->forceFill([
                'number' => $this->numbers->next($edition),
                'user_id' => $user->id,
                'edition_id' => $edition->id,
                'cart_id' => $cart->id,
                'currency' => $price->currency,
                'subtotal' => $price->subtotal->amount,
                'discount' => $price->discountTotal()->amount,
                'total' => $price->total->amount,
                'status' => OrderStatus::Pending,
                'price_snapshot' => $price->toArray(),
                'coupon_id' => $price->coupon['id'] ?? null,
                'expires_at' => now()->addMinutes((int) config('payments.order_ttl_minutes', 60)),
            ])->save();

            // Each entry's gross fee, in category order (sums to the subtotal).
            $units = collect($price->lines)->mapWithKeys(fn (PriceLine $line) => [$line->categoryId => $line->unitPrices])->all();
            foreach ($entries->sortBy('id') as $entry) {
                $order->items()->create(['entry_id' => $entry->id, 'amount' => array_shift($units[$entry->category_id]) ?? 0]);
            }

            Entry::query()->whereKey($entries->modelKeys())->update(['status' => EntryStatus::PendingPayment]);

            if ($order->coupon_id !== null) {
                $this->couponUsage->reserve(Coupon::query()->findOrFail($order->coupon_id), $cart, $order->expires_at);
            }

            activity('orders')->causedBy($user)->performedOn($order)->event('checkout')
                ->withProperties(['total' => $order->total, 'currency' => $order->currency])->log('Checkout started');

            return $order;
        });

        // Nothing to pay (fee waiver / 100% coupon): complete without a gateway.
        if ($order->total === 0) {
            $this->complete->handle($order, null);
        }

        return $order->refresh();
    }

    /**
     * Entrants under 18 pay only after a parent or guardian confirmed (Phase 14).
     *
     * @throws ValidationException
     */
    private function ensureGuardianConsent(User $user, Edition $edition): void
    {
        if (! $this->age->isMinor($user, $edition)) {
            return;
        }

        $confirmed = GuardianConsent::query()
            ->where('user_id', $user->id)->where('edition_id', $edition->id)
            ->whereNotNull('confirmed_at')->exists();

        if (! $confirmed) {
            throw ValidationException::withMessages([
                'guardian' => __('Because you are under 18, a parent or guardian must confirm your entry before you can pay.'),
            ]);
        }
    }
}
