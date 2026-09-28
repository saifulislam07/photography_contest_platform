<?php

namespace App\Services\Payments;

use App\Data\GatewayRedirect;
use App\Data\GatewayResult;
use App\Data\Money;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * A payment provider. Implementations never mark orders paid themselves: they
 * report what the gateway confirmed (GatewayResult) and App\Actions\Orders\
 * HandleGatewayResult applies it through the single completion path.
 */
interface PaymentGateway
{
    /** Config key, e.g. "sslcommerz". */
    public function key(): string;

    public function supportsCurrency(string $currency): bool;

    /**
     * Create the Payment attempt and return where to send the entrant.
     */
    public function initiate(Order $order): GatewayRedirect;

    /**
     * The entrant came back from the gateway (success/fail/cancel URL).
     * Must confirm server-side before reporting success.
     */
    public function handleReturn(Request $request, string $outcome): GatewayResult;

    /**
     * Server-to-server notification (IPN / webhook).
     */
    public function handleWebhook(Request $request): GatewayResult;

    /**
     * Ask the gateway for the current state of a payment (reconciliation).
     */
    public function verify(Payment $payment): GatewayResult;

    /**
     * Phase 11B.
     */
    public function refund(Payment $payment, Money $amount): GatewayResult;
}
