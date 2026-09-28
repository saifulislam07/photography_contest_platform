<?php

namespace App\Actions\Orders;

use App\Data\GatewayResult;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\PaymentFailed;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;

/**
 * Applies what a gateway confirmed: success completes the order (idempotent),
 * failure or cancellation ends the attempt and releases the entries, anything
 * else stays open for reconciliation.
 */
class HandleGatewayResult
{
    public function __construct(
        private readonly CompleteOrder $complete,
        private readonly ReleaseOrder $release,
    ) {
        //
    }

    public function handle(GatewayResult $result): ?Order
    {
        $payment = $result->payment;

        if ($payment === null) {
            return null;
        }

        if ($result->response !== []) {
            $payment->forceFill(['raw_response' => $result->response])->save();
        }

        /** @var Order $order */
        $order = $payment->order()->firstOrFail();

        switch ($result->status) {
            case PaymentStatus::Succeeded:
                $this->complete->handle($order, $payment);
                break;

            case PaymentStatus::Failed:
            case PaymentStatus::Cancelled:
                // A late failure notice must not undo a payment that succeeded.
                if ($payment->status->isOpen()) {
                    $payment->forceFill(['status' => $result->status])->save();
                    $released = $this->release->handle($order, $result->status === PaymentStatus::Cancelled ? OrderStatus::Cancelled : OrderStatus::Failed);

                    // A decline gets an email with a retry link; the entrant who cancelled knows.
                    if ($result->status === PaymentStatus::Failed && $released->status === OrderStatus::Failed) {
                        Mail::to($order->user()->firstOrFail())->queue(new PaymentFailed($released));
                    }
                }
                break;

            default:
                if ($payment->status === PaymentStatus::Initiated) {
                    $payment->forceFill(['status' => PaymentStatus::Pending])->save();
                }
        }

        return $order->refresh();
    }
}
