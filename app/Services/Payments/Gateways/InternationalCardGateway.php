<?php

namespace App\Services\Payments\Gateways;

use App\Data\GatewayRedirect;
use App\Data\GatewayResult;
use App\Data\Money;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentLog;
use App\Services\Payments\VerifiesWebhookSignatures;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * SKELETON for the international card gateway (USD). No provider was chosen yet,
 * so the API calls are TODOs; everything around them — config, payment records,
 * logging, and webhook signature checks — is real and tested. Until a provider is
 * wired in, use the "fake" gateway locally (PAYMENTS_FAKE_ENABLED=true).
 *
 * To implement a provider (Stripe, Paddle, 2Checkout, …):
 *  1. initiate(): create a hosted checkout session for $payment->amount /
 *     $payment->currency with success/cancel URLs from $this->urls() and the
 *     payment's gateway_transaction_id as the reference; return its URL.
 *  2. handleReturn(): never trust the redirect — look the session up via the API
 *     (verify()) and report Succeeded only for a paid session with the same
 *     reference, amount and currency (see BaseGateway::amountMatches()).
 *  3. handleWebhook(): map the provider's event (e.g. "checkout.session.completed",
 *     "payment_intent.payment_failed") to a GatewayResult for the referenced payment.
 *  4. verify(): fetch the session / payment intent by reference.
 *  5. refund(): call the refund API, return ['refund_id' => …] in the response.
 *  6. Adjust verifyWebhookSignature() if the provider signs differently.
 *
 * Webhook signature (default, Stripe-style): header "X-Signature: t=<unix>,v1=<hex>"
 * where hex = HMAC-SHA256("<t>.<raw body>", INTL_GATEWAY_WEBHOOK_SECRET); requests
 * older than 5 minutes are rejected (replay protection).
 */
class InternationalCardGateway extends BaseGateway implements VerifiesWebhookSignatures
{
    public const SIGNATURE_HEADER = 'X-Signature';

    private const TOLERANCE_SECONDS = 300;

    public function initiate(Order $order): GatewayRedirect
    {
        $payment = $this->createPayment($order);
        $this->log->info($this->key, 'initiate (skeleton)', ['order' => $order->number, 'reference' => $payment->gateway_transaction_id]);

        // TODO: create the provider's hosted checkout session and return its URL.
        $payment->forceFill(['status' => PaymentStatus::Failed])->save();

        throw new RuntimeException(__('Card payments are not connected yet.'));
    }

    public function handleReturn(Request $request, string $outcome): GatewayResult
    {
        $payment = $this->findPayment($request->string('reference')->toString());

        // TODO: confirm via the provider API (verify()), never the redirect itself.
        return $payment ? $this->verify($payment) : GatewayResult::unknown(__('We could not find this payment.'));
    }

    public function handleWebhook(Request $request): GatewayResult
    {
        $payment = $this->findPayment((string) data_get($request->all(), 'data.reference'));
        $type = (string) $request->input('type');

        if ($payment === null) {
            return GatewayResult::unknown('Unknown reference.');
        }

        // TODO: map the provider's real event names; these are the common shapes.
        return match ($type) {
            'payment.succeeded' => $this->verify($payment),
            'payment.failed' => new GatewayResult($payment, PaymentStatus::Failed, 'Webhook: payment failed', PaymentLog::redact($request->all())),
            'payment.cancelled' => new GatewayResult($payment, PaymentStatus::Cancelled, 'Webhook: cancelled', PaymentLog::redact($request->all())),
            default => GatewayResult::unknown('Ignored event '.$type),
        };
    }

    public function verify(Payment $payment): GatewayResult
    {
        // TODO: fetch the payment from the provider and check reference, amount and currency.
        return new GatewayResult($payment, PaymentStatus::Pending, 'International gateway not connected yet.');
    }

    public function refund(Payment $payment, Money $amount): GatewayResult
    {
        // TODO: call the provider's refund API.
        return new GatewayResult($payment, PaymentStatus::Failed, 'Refunds through the international gateway are not connected yet.');
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        $header = (string) $request->header(self::SIGNATURE_HEADER, '');

        if ($secret === '' || ! preg_match('/t=(\d+),v1=([a-f0-9]{64})/', $header, $match)) {
            return false;
        }

        [, $timestamp, $signature] = $match;

        if (abs(time() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Builds a valid signature header (tests, local tooling).
     */
    public static function sign(string $body, string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
