<?php

namespace App\Services\Payments\Gateways;

use App\Data\GatewayResult;
use App\Data\Money;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentLog;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Shared plumbing: config, logging, payment records and return URLs.
 */
abstract class BaseGateway implements PaymentGateway
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected readonly string $key,
        protected readonly array $config,
        protected readonly PaymentLog $log,
    ) {
        //
    }

    public function key(): string
    {
        return $this->key;
    }

    public function supportsCurrency(string $currency): bool
    {
        return in_array($currency, (array) ($this->config['currencies'] ?? []), true);
    }

    public function refund(Payment $payment, Money $amount): GatewayResult
    {
        throw new RuntimeException('Refunds arrive in Phase 11B.');
    }

    /**
     * A new attempt for the order, with our own unique transaction id.
     */
    protected function createPayment(Order $order): Payment
    {
        if (! $this->supportsCurrency($order->currency)) {
            throw new RuntimeException("{$this->key} does not accept {$order->currency}.");
        }

        $payment = new Payment([
            'gateway' => $this->key,
            'gateway_transaction_id' => $order->number.'-'.Str::upper(Str::random(8)),
            'amount' => $order->total,
            'currency' => $order->currency,
            'status' => PaymentStatus::Initiated,
        ]);
        $payment->order()->associate($order)->save();

        return $payment;
    }

    protected function findPayment(?string $transactionId): ?Payment
    {
        if (blank($transactionId)) {
            return null;
        }

        return Payment::query()->where('gateway', $this->key)->where('gateway_transaction_id', $transactionId)->first();
    }

    /**
     * @return array{success: string, fail: string, cancel: string, webhook: string}
     */
    protected function urls(): array
    {
        return [
            'success' => route('payments.return', [$this->key, 'success']),
            'fail' => route('payments.return', [$this->key, 'fail']),
            'cancel' => route('payments.return', [$this->key, 'cancel']),
            'webhook' => route('payments.webhook', $this->key),
        ];
    }

    /**
     * Whether a gateway-reported major amount matches the payment exactly.
     */
    protected function amountMatches(Payment $payment, mixed $major, mixed $currency): bool
    {
        if ((string) $currency !== $payment->currency || ! is_numeric($major)) {
            return false;
        }

        return Money::fromMajor((string) $major, $payment->currency)->amount === $payment->amount;
    }
}
