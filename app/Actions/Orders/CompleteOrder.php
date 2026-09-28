<?php

namespace App\Actions\Orders;

use App\Enums\CartStatus;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Models\Cart;
use App\Models\CouponRedemption;
use App\Models\Entry;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Pricing\CouponUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * THE way an order becomes paid (gateway return, IPN, reconciliation, free
 * orders). Runs in a transaction with the order row locked and is idempotent:
 * a second call for a paid order changes nothing and fires nothing.
 *
 * Money that arrives for an order that already expired or was replaced is still
 * accepted: the order becomes paid and its entries are submitted.
 */
class CompleteOrder
{
    public function __construct(private readonly CouponUsage $couponUsage)
    {
        //
    }

    /**
     * @return bool true when this call completed the order, false if it was already paid
     */
    public function handle(Order $order, ?Payment $payment): bool
    {
        $completed = DB::transaction(function () use ($order, $payment) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($payment !== null && $payment->status !== PaymentStatus::Succeeded) {
                $payment->forceFill(['status' => PaymentStatus::Succeeded, 'verified_at' => $payment->verified_at ?? now()])->save();
            }

            if ($locked->status->isPaid()) {
                return false;
            }

            if ($locked->status !== OrderStatus::Pending) {
                Log::channel('payments')->warning('Payment received for a non-pending order; completing it.', [
                    'order' => $locked->number, 'status' => $locked->status->value, 'payment' => $payment?->id,
                ]);
            }

            $locked->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now(), 'expires_at' => null])->save();

            $entryIds = $locked->items()->pluck('entry_id');
            Entry::query()->whereKey($entryIds)
                ->where('status', '!=', EntryStatus::Submitted)
                ->update(['status' => EntryStatus::Submitted, 'submitted_at' => now()]);

            if ($locked->cart_id !== null) {
                $cart = Cart::query()->find($locked->cart_id);

                if ($cart !== null) {
                    $cart->items()->whereIn('entry_id', $entryIds)->delete();
                    $this->couponUsage->release($cart);

                    if ($cart->status === CartStatus::Open && ! $cart->items()->exists()) {
                        $cart->close(CartStatus::CheckedOut);
                    }
                }
            }

            if ($locked->coupon_id !== null && $locked->discount > 0) {
                CouponRedemption::query()->firstOrCreate(
                    ['order_id' => $locked->id],
                    ['coupon_id' => $locked->coupon_id, 'user_id' => $locked->user_id, 'amount' => $locked->discount, 'currency' => $locked->currency],
                );
            }

            activity('orders')->performedOn($locked)->event('paid')
                ->withProperties(['payment' => $payment?->id, 'gateway' => $payment->gateway ?? 'free'])
                ->log('Order paid');

            return true;
        });

        if ($completed) {
            OrderPaid::dispatch($order->refresh());
        }

        return $completed;
    }
}
