<?php

namespace App\Actions\Orders;

use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Models\Cart;
use App\Models\Entry;
use App\Models\Order;
use App\Services\Pricing\CouponUsage;
use Illuminate\Support\Facades\DB;

/**
 * Ends an unpaid order (failed, cancelled or expired): its entries go back to
 * the cart and the coupon hold is released. Paid orders are never touched.
 */
class ReleaseOrder
{
    public function __construct(private readonly CouponUsage $couponUsage)
    {
        //
    }

    public function handle(Order $order, OrderStatus $status): Order
    {
        return DB::transaction(function () use ($order, $status) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Pending) {
                return $locked;
            }

            $locked->forceFill(['status' => $status, 'expires_at' => null])->save();

            Entry::query()
                ->whereKey($locked->items()->pluck('entry_id'))
                ->where('status', EntryStatus::PendingPayment)
                ->update(['status' => EntryStatus::InCart]);

            if ($locked->cart_id !== null && ($cart = Cart::query()->find($locked->cart_id)) !== null) {
                $this->couponUsage->release($cart);
            }

            activity('orders')->performedOn($locked)->event($status->value)->log('Order '.$status->value);

            return $locked;
        });
    }
}
