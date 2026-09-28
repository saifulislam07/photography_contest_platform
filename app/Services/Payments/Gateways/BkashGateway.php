<?php

namespace App\Services\Payments\Gateways;

use App\Data\GatewayRedirect;
use App\Data\GatewayResult;
use App\Data\Money;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * bKash tokenized checkout (v1.2.0-beta), BDT only.
 *
 * Flow: grant token (cached; refreshed with the refresh token before it runs out)
 * → create payment → the entrant approves in the bKash app/page → bKash calls our
 * callback with paymentID and status → we EXECUTE the payment server-side and
 * check amount, currency and invoice number. A repeated callback finds the
 * payment already completed via the status query; completion is idempotent.
 *
 * @see https://developer.bka.sh/docs/tokenized-checkout-process
 */
class BkashGateway extends BaseGateway
{
    private const SANDBOX = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';

    private const LIVE = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

    /** bKash refresh tokens stay valid for 28 days. */
    private const REFRESH_TOKEN_TTL = 60 * 60 * 24 * 27;

    public function initiate(Order $order): GatewayRedirect
    {
        $payment = $this->createPayment($order);
        $invoiceNumber = $payment->gateway_transaction_id;

        $request = [
            'mode' => '0011',
            'payerReference' => (string) $order->user_id,
            'callbackURL' => $this->urls()['success'],
            'amount' => number_format($payment->money()->toMajor(), 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $invoiceNumber,
        ];

        $response = $this->call('/tokenized/checkout/create', $request);
        $payment->forceFill(['raw_request' => $request, 'raw_response' => PaymentLog::redact($response)])->save();

        if (($response['statusCode'] ?? null) !== '0000' || blank($response['paymentID'] ?? null) || blank($response['bkashURL'] ?? null)) {
            $payment->forceFill(['status' => PaymentStatus::Failed])->save();

            throw new RuntimeException(__('bKash could not start the payment: :reason', ['reason' => $response['statusMessage'] ?? __('unknown error')]));
        }

        // From now on the payment is known by bKash's paymentID (callbacks carry only that).
        $payment->forceFill(['gateway_transaction_id' => (string) $response['paymentID']])->save();
        $this->log->info($this->key, 'created', ['order' => $order->number, 'paymentID' => $response['paymentID']]);

        return new GatewayRedirect((string) $response['bkashURL']);
    }

    /**
     * bKash has one callback URL; ?status=success|failure|cancel tells the outcome.
     */
    public function handleReturn(Request $request, string $outcome): GatewayResult
    {
        $payment = $this->findPayment($request->string('paymentID')->toString());
        $status = strtolower($request->string('status')->toString());
        $this->log->info($this->key, "callback: {$status}", ['payload' => $request->all()]);

        if ($payment === null) {
            return GatewayResult::unknown(__('We could not find this payment.'));
        }

        if ($status !== 'success') {
            return new GatewayResult($payment, $status === 'cancel' ? PaymentStatus::Cancelled : PaymentStatus::Failed, __('The bKash payment was not completed.'), PaymentLog::redact($request->all()));
        }

        $executed = $this->call('/tokenized/checkout/execute', ['paymentID' => $payment->gateway_transaction_id]);

        if (($executed['statusCode'] ?? null) === '0000' && ($executed['transactionStatus'] ?? null) === 'Completed') {
            return $this->confirmed($payment, $executed);
        }

        // Already executed (duplicate callback) or a hiccup: ask for the real status.
        return $this->verify($payment);
    }

    /**
     * bKash tokenized checkout has no server-to-server notification; reconciliation
     * covers lost callbacks.
     */
    public function handleWebhook(Request $request): GatewayResult
    {
        return GatewayResult::unknown('bKash sends no webhooks.');
    }

    public function verify(Payment $payment): GatewayResult
    {
        $response = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $payment->gateway_transaction_id]);
        $status = (string) ($response['transactionStatus'] ?? '');

        return match (true) {
            ($response['statusCode'] ?? null) === '0000' && $status === 'Completed' => $this->confirmed($payment, $response),
            in_array($status, ['Failed', 'Cancelled', 'Expired'], true) => new GatewayResult($payment, $status === 'Cancelled' ? PaymentStatus::Cancelled : PaymentStatus::Failed, 'bKash reports '.$status, $response),
            default => new GatewayResult($payment, PaymentStatus::Pending, 'bKash status '.($status ?: 'unknown'), $response),
        };
    }

    public function refund(Payment $payment, Money $amount): GatewayResult
    {
        $trxId = $payment->raw_response['trxID'] ?? null;

        if (blank($trxId)) {
            return new GatewayResult($payment, PaymentStatus::Failed, __('The bKash transaction id of this payment is unknown.'));
        }

        $response = $this->call('/tokenized/checkout/payment/refund', [
            'paymentID' => $payment->gateway_transaction_id,
            'amount' => number_format($amount->toMajor(), 2, '.', ''),
            'trxID' => $trxId,
            'sku' => 'entry-fee',
            'reason' => 'Entry fee refund',
        ]);

        $ok = ($response['statusCode'] ?? '0000') === '0000' && ($response['transactionStatus'] ?? null) === 'Completed';

        return new GatewayResult(
            $payment,
            $ok ? PaymentStatus::Succeeded : PaymentStatus::Failed,
            $ok ? 'Refund completed.' : (string) ($response['statusMessage'] ?? 'Refund refused.'),
            [...$response, 'refund_id' => $response['refundTrxID'] ?? null],
        );
    }

    /**
     * The id_token for API calls: cached until shortly before it expires, then
     * renewed with the refresh token (or granted anew when that is gone too).
     */
    public function token(): string
    {
        $cacheKey = "payments.bkash.{$this->config['app_key']}";

        if ($token = Cache::get("{$cacheKey}.id_token")) {
            return (string) $token;
        }

        $refreshToken = Cache::get("{$cacheKey}.refresh_token");
        $body = ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']];

        $response = $refreshToken
            ? $this->tokenRequest('/tokenized/checkout/token/refresh', [...$body, 'refresh_token' => $refreshToken])
            : [];

        // A refused refresh (expired/revoked) falls back to a fresh grant.
        if (blank($response['id_token'] ?? null)) {
            $response = $this->tokenRequest('/tokenized/checkout/token/grant', $body);
        }

        if (blank($response['id_token'] ?? null)) {
            throw new RuntimeException('bKash refused the token request: '.($response['statusMessage'] ?? $response['msg'] ?? 'unknown error'));
        }

        $ttl = max(60, (int) ($response['expires_in'] ?? 3600) - 120);
        Cache::put("{$cacheKey}.id_token", $response['id_token'], $ttl);
        Cache::put("{$cacheKey}.refresh_token", $response['refresh_token'] ?? $refreshToken, self::REFRESH_TOKEN_TTL);

        return (string) $response['id_token'];
    }

    /**
     * @param  array<string, mixed>  $data  a completed bKash payment record
     */
    private function confirmed(Payment $payment, array $data): GatewayResult
    {
        $ok = $this->amountMatches($payment, $data['amount'] ?? null, $data['currency'] ?? null)
            && ($data['paymentID'] ?? $payment->gateway_transaction_id) === $payment->gateway_transaction_id;

        return $ok
            ? new GatewayResult($payment, PaymentStatus::Succeeded, 'Completed.', PaymentLog::redact($data))
            : new GatewayResult($payment, PaymentStatus::Pending, 'Completed payment does not match (amount, currency or paymentID).', PaymentLog::redact($data));
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function tokenRequest(string $path, array $body): array
    {
        try {
            $response = (array) Http::timeout(30)->acceptJson()
                ->withHeaders(['username' => $this->config['username'], 'password' => $this->config['password']])
                ->post($this->base().$path, $body)->json();
        } catch (ConnectionException $e) {
            $this->log->warning($this->key, 'token request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }

        $this->log->info($this->key, "token {$path}", ['response' => $response]);

        return $response;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(string $path, array $body): array
    {
        try {
            $response = (array) Http::timeout((int) ($this->config['timeout'] ?? 30))->acceptJson()
                ->withHeaders(['Authorization' => $this->token(), 'X-App-Key' => $this->config['app_key']])
                ->post($this->base().$path, $body)->json();
        } catch (ConnectionException $e) {
            $this->log->warning($this->key, 'connection failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }

        $this->log->info($this->key, "api {$path}", ['request' => $body, 'response' => $response]);

        return PaymentLog::redact($response);
    }

    private function base(): string
    {
        return ($this->config['sandbox'] ?? true) ? self::SANDBOX : self::LIVE;
    }
}
