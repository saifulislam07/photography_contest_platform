<?php

namespace App\Data;

use App\Enums\PaymentStatus;
use App\Models\Payment;

/**
 * What a gateway confirmed about a payment. `status` Succeeded is only ever set
 * after server-side verification (amount and currency checked).
 */
final readonly class GatewayResult
{
    /**
     * @param  array<string, mixed>  $response  redacted gateway response, stored on the payment
     */
    public function __construct(
        public ?Payment $payment,
        public PaymentStatus $status,
        public string $message = '',
        public array $response = [],
    ) {
        //
    }

    public static function unknown(string $message): self
    {
        return new self(null, PaymentStatus::Pending, $message);
    }
}
