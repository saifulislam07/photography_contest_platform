<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Log;

/**
 * Logs every gateway interaction to the `payments` channel with secrets redacted.
 * The same redaction is used for raw_request/raw_response on payments.
 */
class PaymentLog
{
    /** Keys whose values never reach logs or the database. */
    private const SECRET_KEYS = [
        'store_passwd', 'store_password', 'password', 'app_secret', 'secret', 'secret_key',
        'token', 'id_token', 'refresh_token', 'authorization', 'card_number', 'cvv', 'card_no',
    ];

    /**
     * @param  array<string, mixed>  $context
     */
    public function info(string $gateway, string $event, array $context = []): void
    {
        Log::channel('payments')->info("[{$gateway}] {$event}", self::redact($context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function warning(string $gateway, string $event, array $context = []): void
    {
        Log::channel('payments')->warning("[{$gateway}] {$event}", self::redact($context));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }
}
