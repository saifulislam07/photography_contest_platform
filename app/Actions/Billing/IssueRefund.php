<?php

namespace App\Actions\Billing;

use App\Data\Money;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Entry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Services\Payments\GatewayManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Gives (part of) a paid order back through the gateway's refund API.
 *
 * The refund row is created first (pending, so parallel refunds cannot exceed
 * the paid amount), then the gateway is called outside any lock, then the result
 * is applied: partial → partially_refunded; everything back → refunded and the
 * entries are withdrawn. A credit note follows for every successful refund.
 */
class IssueRefund
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly IssueInvoice $issueInvoice,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(Order $order, int $amount, string $reason, User $by): Refund
    {
        [$refund, $payment] = DB::transaction(function () use ($order, $amount, $reason, $by) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [OrderStatus::Paid, OrderStatus::PartiallyRefunded], true)) {
                throw ValidationException::withMessages(['amount' => __('Only paid orders can be refunded.')]);
            }

            /** @var Payment|null $payment */
            $payment = $locked->payments()->where('status', PaymentStatus::Succeeded)->first();

            if ($payment === null) {
                throw ValidationException::withMessages(['amount' => __('This order has no gateway payment to refund (it was free).')]);
            }

            $held = (int) $locked->refunds()->whereIn('status', [RefundStatus::Succeeded, RefundStatus::Pending])->sum('amount');
            $refundable = $payment->amount - $held;

            if ($amount < 1 || $amount > $refundable) {
                throw ValidationException::withMessages(['amount' => __('You can refund between :min and :max.', [
                    'min' => (new Money(1, $locked->currency))->format(),
                    'max' => (new Money(max(0, $refundable), $locked->currency))->format(),
                ])]);
            }

            $refund = Refund::create([
                'order_id' => $locked->id,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'currency' => $locked->currency,
                'reason' => $reason,
                'status' => RefundStatus::Pending,
                'requested_by' => $by->id,
            ]);

            return [$refund, $payment];
        });

        try {
            $result = $this->gateways->get($payment->gateway)->refund($payment, $refund->money());
        } catch (Throwable $e) {
            report($e);
            $refund->update(['status' => RefundStatus::Failed, 'failure_reason' => mb_substr($e->getMessage(), 0, 500), 'processed_at' => now()]);

            return $refund;
        }

        if ($result->status !== PaymentStatus::Succeeded) {
            $refund->update([
                'status' => RefundStatus::Failed,
                'failure_reason' => mb_substr($result->message ?: __('The gateway refused the refund.'), 0, 500),
                'raw_response' => $result->response,
                'processed_at' => now(),
            ]);

            return $refund;
        }

        DB::transaction(function () use ($refund, $result, $order) {
            $refund->update([
                'status' => RefundStatus::Succeeded,
                'gateway_refund_id' => isset($result->response['refund_id']) ? (string) $result->response['refund_id'] : null,
                'raw_response' => $result->response,
                'processed_at' => now(),
            ]);

            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $fullyRefunded = $locked->refundedAmount() >= $locked->total;

            $locked->forceFill(['status' => $fullyRefunded ? OrderStatus::Refunded : OrderStatus::PartiallyRefunded])->save();

            if ($fullyRefunded) {
                Entry::query()
                    ->whereKey($locked->items()->pluck('entry_id'))
                    ->where('status', EntryStatus::Submitted)
                    ->update(['status' => EntryStatus::Withdrawn, 'withdrawn_at' => now()]);
            }

            activity('refunds')->performedOn($locked)->event('refunded')
                ->withProperties(['refund' => $refund->id, 'amount' => $refund->amount, 'full' => $fullyRefunded])
                ->log($fullyRefunded ? 'Order fully refunded' : 'Order partially refunded');
        });

        $this->issueInvoice->handle($order, $refund);

        return $refund->refresh();
    }
}
