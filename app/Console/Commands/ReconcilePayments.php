<?php

namespace App\Console\Commands;

use App\Actions\Orders\HandleGatewayResult;
use App\Actions\Orders\ReleaseOrder;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\GatewayManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every 10 minutes: ask the gateways about payments still open after 15 minutes
 * (a lost return or IPN must not lose a payment), then expire unpaid orders past
 * their expiry and give their entries and coupon hold back.
 */
#[Signature('payments:reconcile')]
#[Description('Verify open payments with their gateway and expire unpaid orders (scheduled every 10 minutes)')]
class ReconcilePayments extends Command
{
    public function handle(GatewayManager $gateways, HandleGatewayResult $apply, ReleaseOrder $release): int
    {
        $verified = 0;

        Payment::query()
            ->whereIn('status', [PaymentStatus::Initiated, PaymentStatus::Pending])
            ->where('created_at', '<=', now()->subMinutes((int) config('payments.reconcile_after_minutes', 15)))
            ->where('created_at', '>=', now()->subDays(7))
            ->with('order')
            ->chunkById(100, function ($payments) use ($gateways, $apply, &$verified) {
                foreach ($payments as $payment) {
                    if (! $gateways->has($payment->gateway)) {
                        continue;
                    }

                    try {
                        $apply->handle($gateways->get($payment->gateway)->verify($payment));
                        $verified++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        $expired = 0;

        // Checked after verification, so a payment that just got confirmed wins.
        Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($orders) use ($release, &$expired) {
                foreach ($orders as $order) {
                    $release->handle($order, OrderStatus::Expired);
                    $expired++;
                }
            });

        $this->info("Verified {$verified} payment(s), expired {$expired} order(s).");

        return self::SUCCESS;
    }
}
