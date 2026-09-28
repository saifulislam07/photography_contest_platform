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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SSLCommerz (Bangladesh; bKash, Nagad, cards, net banking) — API v4.
 *
 * Flow: initiate a session → the entrant pays on SSLCommerz → the browser comes
 * back to success/fail/cancel and SSLCommerz also calls the IPN. Neither is
 * trusted on its own: a payment only counts after the validation API confirms
 * it (status VALID/VALIDATED, same tran_id, same amount and currency).
 *
 * @see https://developer.sslcommerz.com/doc/v4/
 */
class SSLCommerzGateway extends BaseGateway
{
    private const SANDBOX = 'https://sandbox.sslcommerz.com';

    private const LIVE = 'https://securepay.sslcommerz.com';

    public function initiate(Order $order): GatewayRedirect
    {
        $payment = $this->createPayment($order);
        $order->loadMissing('user.profile', 'items');
        $user = $order->user;
        $urls = $this->urls();

        $request = [
            'store_id' => $this->config['store_id'],
            'store_passwd' => $this->config['store_password'],
            'total_amount' => number_format($payment->money()->toMajor(), 2, '.', ''),
            'currency' => $payment->currency,
            'tran_id' => $payment->gateway_transaction_id,
            'success_url' => $urls['success'],
            'fail_url' => $urls['fail'],
            'cancel_url' => $urls['cancel'],
            'ipn_url' => $urls['webhook'],
            'cus_name' => Str::limit($user->name, 50, ''),
            'cus_email' => $user->email,
            'cus_phone' => $user->profile?->phone ?: '01700000000',
            'cus_add1' => $user->profile?->city ?: 'N/A',
            'cus_city' => $user->profile?->city ?: 'N/A',
            'cus_country' => (string) ($user->country ?: 'BD'),
            'shipping_method' => 'NO',
            'num_of_item' => $order->items->count(),
            'product_name' => 'Contest entry fees '.$order->number,
            'product_category' => 'Entry fee',
            'product_profile' => 'non-physical-goods',
            'value_a' => $order->number,
        ];

        $response = $this->post('/gwprocess/v4/api.php', $request);
        $payment->forceFill(['raw_request' => PaymentLog::redact($request), 'raw_response' => PaymentLog::redact($response)])->save();

        if (($response['status'] ?? null) !== 'SUCCESS' || blank($response['GatewayPageURL'] ?? null)) {
            $payment->forceFill(['status' => PaymentStatus::Failed])->save();
            $this->log->warning($this->key, 'initiate failed', ['order' => $order->number, 'response' => $response]);

            throw new RuntimeException(__('The payment page could not be opened: :reason', ['reason' => $response['failedreason'] ?? __('unknown error')]));
        }

        $this->log->info($this->key, 'initiated', ['order' => $order->number, 'tran_id' => $payment->gateway_transaction_id]);

        return new GatewayRedirect((string) $response['GatewayPageURL']);
    }

    public function handleReturn(Request $request, string $outcome): GatewayResult
    {
        $payment = $this->findPayment($request->string('tran_id')->toString());
        $this->log->info($this->key, "return: {$outcome}", ['payload' => $request->except([])]);

        if ($payment === null) {
            return GatewayResult::unknown(__('We could not find this payment.'));
        }

        // Fail/cancel pages still get verified: a cancelled page can hide a completed payment.
        if ($outcome !== 'success' && blank($request->input('val_id'))) {
            $verified = $this->verify($payment);

            return $verified->status === PaymentStatus::Succeeded
                ? $verified
                : new GatewayResult($payment, $outcome === 'cancel' ? PaymentStatus::Cancelled : PaymentStatus::Failed, __('The payment was not completed.'), PaymentLog::redact($request->all()));
        }

        return $this->validate($payment, (string) $request->input('val_id'));
    }

    public function handleWebhook(Request $request): GatewayResult
    {
        $payment = $this->findPayment($request->string('tran_id')->toString());
        $this->log->info($this->key, 'ipn', ['payload' => $request->all()]);

        if ($payment === null) {
            return GatewayResult::unknown('Unknown tran_id.');
        }

        $status = strtoupper((string) $request->input('status'));

        if (in_array($status, ['FAILED', 'CANCELLED', 'UNATTEMPTED', 'EXPIRED'], true)) {
            return new GatewayResult($payment, $status === 'CANCELLED' ? PaymentStatus::Cancelled : PaymentStatus::Failed, 'IPN '.$status, PaymentLog::redact($request->all()));
        }

        return filled($request->input('val_id'))
            ? $this->validate($payment, (string) $request->input('val_id'))
            : $this->verify($payment);
    }

    /**
     * Transaction query by our tran_id (used by reconciliation).
     */
    public function verify(Payment $payment): GatewayResult
    {
        $response = $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => $payment->gateway_transaction_id,
            'store_id' => $this->config['store_id'],
            'store_passwd' => $this->config['store_password'],
            'format' => 'json',
        ]);

        /** @var list<array<string, mixed>> $elements */
        $elements = (array) ($response['element'] ?? []);
        $statuses = array_map(fn (array $element) => strtoupper((string) ($element['status'] ?? '')), $elements);

        foreach ($elements as $element) {
            if (in_array(strtoupper((string) ($element['status'] ?? '')), ['VALID', 'VALIDATED'], true)) {
                return $this->confirmed($payment, $element);
            }
        }

        if ($elements !== [] && array_diff($statuses, ['FAILED', 'CANCELLED', 'UNATTEMPTED', 'EXPIRED']) === []) {
            return new GatewayResult($payment, in_array('CANCELLED', $statuses, true) ? PaymentStatus::Cancelled : PaymentStatus::Failed, 'Gateway reports '.implode(', ', $statuses), $response);
        }

        return new GatewayResult($payment, PaymentStatus::Pending, 'Not confirmed yet.', $response);
    }

    /**
     * Refund API (by the bank transaction id from the validation response).
     */
    public function refund(Payment $payment, Money $amount): GatewayResult
    {
        $bankTransactionId = $payment->raw_response['bank_tran_id'] ?? null;

        if (blank($bankTransactionId)) {
            return new GatewayResult($payment, PaymentStatus::Failed, __('The bank transaction id of this payment is unknown; refund it in the SSLCommerz panel.'));
        }

        $response = $this->get('/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $bankTransactionId,
            'refund_amount' => number_format($amount->toMajor(), 2, '.', ''),
            'refund_remarks' => 'Entry fee refund',
            'refe_id' => $payment->gateway_transaction_id,
            'store_id' => $this->config['store_id'],
            'store_passwd' => $this->config['store_password'],
            'format' => 'json',
        ]);

        $ok = ($response['APIConnect'] ?? null) === 'DONE' && in_array(strtolower((string) ($response['status'] ?? '')), ['success', 'processing'], true);

        return new GatewayResult(
            $payment,
            $ok ? PaymentStatus::Succeeded : PaymentStatus::Failed,
            $ok ? 'Refund accepted.' : (string) ($response['errorReason'] ?? 'Refund refused.'),
            [...$response, 'refund_id' => $response['refund_ref_id'] ?? null],
        );
    }

    /**
     * Order validation API: the authoritative check of a val_id.
     */
    private function validate(Payment $payment, string $valId): GatewayResult
    {
        $response = $this->get('/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $this->config['store_id'],
            'store_passwd' => $this->config['store_password'],
            'v' => 1,
            'format' => 'json',
        ]);

        if (! in_array(strtoupper((string) ($response['status'] ?? '')), ['VALID', 'VALIDATED'], true)) {
            return new GatewayResult($payment, PaymentStatus::Failed, 'Validation status '.($response['status'] ?? 'missing'), $response);
        }

        return $this->confirmed($payment, $response);
    }

    /**
     * @param  array<string, mixed>  $data  a VALID/VALIDATED record from SSLCommerz
     */
    private function confirmed(Payment $payment, array $data): GatewayResult
    {
        $sameTransaction = ($data['tran_id'] ?? null) === $payment->gateway_transaction_id;
        // currency_amount/currency_type are what the entrant was charged in our currency.
        $amountOk = $this->amountMatches($payment, $data['currency_amount'] ?? $data['amount'] ?? null, $data['currency_type'] ?? $data['currency'] ?? null);

        if (! $sameTransaction || ! $amountOk) {
            $this->log->warning($this->key, 'validation mismatch', ['payment' => $payment->id, 'data' => $data]);

            return new GatewayResult($payment, PaymentStatus::Pending, 'Validated transaction does not match this payment (tran_id, amount or currency).', PaymentLog::redact($data));
        }

        return new GatewayResult($payment, PaymentStatus::Succeeded, 'Validated.', PaymentLog::redact($data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function post(string $path, array $data): array
    {
        try {
            return (array) Http::asForm()->timeout((int) ($this->config['timeout'] ?? 30))->post($this->base().$path, $data)->json();
        } catch (ConnectionException $e) {
            $this->log->warning($this->key, 'connection failed', ['path' => $path, 'error' => $e->getMessage()]);

            return ['status' => 'FAILED', 'failedreason' => 'Could not reach SSLCommerz.'];
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query): array
    {
        try {
            $response = (array) Http::timeout((int) ($this->config['timeout'] ?? 30))->get($this->base().$path, $query)->json();
        } catch (ConnectionException $e) {
            $this->log->warning($this->key, 'connection failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }

        $this->log->info($this->key, "api {$path}", ['query' => $query, 'response' => $response]);

        return PaymentLog::redact($response);
    }

    private function base(): string
    {
        return ($this->config['sandbox'] ?? true) ? self::SANDBOX : self::LIVE;
    }
}
