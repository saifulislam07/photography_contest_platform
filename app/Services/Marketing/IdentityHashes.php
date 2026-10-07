<?php

namespace App\Services\Marketing;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * One-way fingerprints for spotting self-referrals (Phase 24): HMAC-SHA256 with the app
 * key of an IP address, and of the payer behind a payment where the gateway tells us
 * (masked card number, wallet number, payer email). Never the values themselves.
 */
class IdentityHashes
{
    /** Gateway response fields that identify the payer (SSLCommerz, bKash, generic). */
    private const PAYER_FIELDS = ['card_no', 'card_number', 'customerMsisdn', 'customer_msisdn', 'payer_email', 'payerEmail', 'sender_number'];

    public function ip(?string $ip): ?string
    {
        return $ip ? hash_hmac('sha256', 'ip|'.$ip, (string) config('app.key')) : null;
    }

    public function payment(Payment $payment): ?string
    {
        $value = $this->find((array) $payment->raw_response);

        return $value === null ? null : hash_hmac('sha256', 'payer|'.Str::lower(preg_replace('/\s+/', '', $value) ?? $value), (string) config('app.key'));
    }

    /**
     * Payer fingerprints of a user's successful payments.
     *
     * @return list<string>
     */
    public function payerHashes(User $user): array
    {
        return Payment::query()->where('status', PaymentStatus::Succeeded->value)
            ->whereHas('order', fn ($q) => $q->where('user_id', $user->id))
            ->get(['id', 'raw_response'])
            ->map(fn (Payment $payment) => $this->payment($payment))
            ->filter()->unique()->values()->all();
    }

    /**
     * @param  array<mixed>  $data
     */
    private function find(array $data): ?string
    {
        foreach ($data as $key => $value) {
            if (is_array($value) && ($found = $this->find($value)) !== null) {
                return $found;
            }

            if (in_array((string) $key, self::PAYER_FIELDS, true) && is_scalar($value) && trim((string) $value) !== '') {
                return (string) $value;
            }
        }

        return null;
    }
}
