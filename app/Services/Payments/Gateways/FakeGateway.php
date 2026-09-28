<?php

namespace App\Services\Payments\Gateways;

use App\Data\GatewayRedirect;
use App\Data\GatewayResult;
use App\Data\Money;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * LOCAL/TESTING ONLY: a pretend gateway. Its "payment page" lets you approve,
 * decline or cancel; the decision is stored on the payment and read back by
 * verify(), just like a real gateway's server-side check.
 */
class FakeGateway extends BaseGateway
{
    public function initiate(Order $order): GatewayRedirect
    {
        $payment = $this->createPayment($order);
        $this->log->info($this->key, 'initiated', ['order' => $order->number, 'tran_id' => $payment->gateway_transaction_id]);

        return new GatewayRedirect(route('payments.fake.show', $payment->gateway_transaction_id));
    }

    public function handleReturn(Request $request, string $outcome): GatewayResult
    {
        $payment = $this->findPayment($request->string('tran_id')->toString());

        // The browser's outcome is ignored: only the stored decision counts.
        return $payment ? $this->verify($payment) : GatewayResult::unknown(__('We could not find this payment.'));
    }

    public function handleWebhook(Request $request): GatewayResult
    {
        $payment = $this->findPayment($request->string('tran_id')->toString());

        return $payment ? $this->verify($payment) : GatewayResult::unknown('Unknown tran_id.');
    }

    public function refund(Payment $payment, Money $amount): GatewayResult
    {
        $this->log->info($this->key, 'refund', ['payment' => $payment->id, 'amount' => $amount->amount]);

        return new GatewayResult($payment, PaymentStatus::Succeeded, 'Fake refund.', ['refund_id' => 'FAKE-RF-'.Str::upper(Str::random(8)), 'amount' => $amount->amount]);
    }

    public function verify(Payment $payment): GatewayResult
    {
        $decision = $payment->raw_response['fake_decision'] ?? null;

        $status = match ($decision) {
            'approve' => PaymentStatus::Succeeded,
            'decline' => PaymentStatus::Failed,
            'cancel' => PaymentStatus::Cancelled,
            default => PaymentStatus::Pending,
        };

        return new GatewayResult($payment, $status, 'Fake gateway: '.($decision ?? 'no decision yet'));
    }
}
