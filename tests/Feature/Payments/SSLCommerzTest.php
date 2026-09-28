<?php

require_once __DIR__.'/PaymentTestSupport.php';

use App\Actions\Orders\Checkout;
use App\Actions\Orders\HandleGatewayResult;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderPaid;
use App\Jobs\ProcessGatewayWebhook;
use App\Models\Entry;
use App\Models\Payment;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const SSL_BASE = 'https://sandbox.sslcommerz.com';

beforeEach(function () {
    config(['payments.gateways.sslcommerz' => [
        ...config('payments.gateways.sslcommerz'),
        'enabled' => true, 'sandbox' => true, 'store_id' => 'teststore', 'store_password' => 'super-secret-pass',
    ]]);

    $this->edition = paymentEdition();
    [$this->user, $this->cart] = cartWithEntries($this->edition);
    $this->order = app(Checkout::class)->handle($this->user, $this->edition);
    $this->gateway = app(GatewayManager::class)->get('sslcommerz');
});

function sslInitiate(): Payment
{
    Http::fake([SSL_BASE.'/gwprocess/v4/api.php' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => SSL_BASE.'/EasyCheckOut/abc', 'sessionkey' => 'abc'])]);
    test()->gateway->initiate(test()->order);

    return Payment::sole();
}

/**
 * Fake the validation API (by val_id) and the transaction query API (by tran_id).
 */
function sslApis(Payment $payment, string $status = 'VALID', ?string $amount = '2000.00', string $currency = 'BDT', array $query = []): void
{
    $record = ['status' => $status, 'tran_id' => $payment->gateway_transaction_id, 'val_id' => 'VAL1', 'amount' => $amount, 'currency_amount' => $amount, 'currency_type' => $currency, 'currency' => $currency];

    Http::fake([
        SSL_BASE.'/validator/api/validationserverAPI.php*' => Http::response($record),
        SSL_BASE.'/validator/api/merchantTransIDvalidationAPI.php*' => Http::response(['APIConnect' => 'DONE', 'element' => $query ?: [$record]]),
    ]);
}

it('opens a session with the order details and stores the request without secrets', function () {
    $payment = sslInitiate();

    Http::assertSent(fn (HttpRequest $request) => $request['store_passwd'] === 'super-secret-pass'
        && $request['total_amount'] === '2000.00'
        && $request['currency'] === 'BDT'
        && $request['tran_id'] === $payment->gateway_transaction_id
        && $request['ipn_url'] === route('payments.webhook', 'sslcommerz'));

    expect($payment->raw_request['store_passwd'])->toBe('[redacted]')
        ->and($payment->raw_request['store_id'])->toBe('teststore')
        ->and($payment->gateway_transaction_id)->toStartWith('PC27-000001-');
});

it('reports a failed session and marks the attempt failed', function () {
    Http::fake([SSL_BASE.'/gwprocess/v4/api.php' => Http::response(['status' => 'FAILED', 'failedreason' => 'Store Credential Error'])]);

    expect(fn () => $this->gateway->initiate($this->order))->toThrow(RuntimeException::class, 'Store Credential Error');
    expect(Payment::sole()->status)->toBe(PaymentStatus::Failed);
});

it('marks the order paid only after the validation API confirms the payment', function () {
    Event::fake([OrderPaid::class]);
    $payment = sslInitiate();
    sslApis($payment);

    $this->post(route('payments.return', ['sslcommerz', 'success']), ['tran_id' => $payment->gateway_transaction_id, 'val_id' => 'VAL1', 'status' => 'VALID'])
        ->assertRedirect(route('account.orders.show', $this->order));

    expect($this->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->fresh()->verified_at)->not->toBeNull()
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::Submitted]);
    Event::assertDispatchedTimes(OrderPaid::class, 1);
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'validationserverAPI.php') && str_contains($request->url(), 'val_id=VAL1'));
});

it('never trusts the browser: a forged success without a valid val_id is not paid', function () {
    $payment = sslInitiate();
    sslApis($payment, status: 'INVALID_TRANSACTION');

    $this->post(route('payments.return', ['sslcommerz', 'success']), ['tran_id' => $payment->gateway_transaction_id, 'val_id' => 'FORGED', 'status' => 'VALID']);

    expect($this->order->fresh()->status)->toBe(OrderStatus::Failed)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::InCart]);
});

it('does not complete when the validated amount or currency differs', function (string $amount, string $currency) {
    $payment = sslInitiate();
    sslApis($payment, amount: $amount, currency: $currency);

    $this->post(route('payments.return', ['sslcommerz', 'success']), ['tran_id' => $payment->gateway_transaction_id, 'val_id' => 'VAL1']);

    expect($this->order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);
})->with([
    'less money' => ['10.00', 'BDT'],
    'other currency' => ['2000.00', 'USD'],
]);

it('handles duplicate returns and IPNs exactly once', function () {
    Event::fake([OrderPaid::class]);
    $payment = sslInitiate();
    sslApis($payment);
    $payload = ['tran_id' => $payment->gateway_transaction_id, 'val_id' => 'VAL1', 'status' => 'VALID'];

    $this->post(route('payments.return', ['sslcommerz', 'success']), $payload);
    $this->post(route('payments.return', ['sslcommerz', 'success']), $payload);
    (new ProcessGatewayWebhook('sslcommerz', $payload))->handle(app(GatewayManager::class), app(HandleGatewayResult::class));

    expect($this->order->fresh()->status)->toBe(OrderStatus::Paid);
    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

it('releases the entries when the entrant cancels or the payment fails', function (string $outcome, OrderStatus $expected) {
    $payment = sslInitiate();
    sslApis($payment, query: [['status' => 'CANCELLED', 'tran_id' => $payment->gateway_transaction_id]]);

    $this->post(route('payments.return', ['sslcommerz', $outcome]), ['tran_id' => $payment->gateway_transaction_id, 'status' => strtoupper($outcome)])
        ->assertRedirect(route('account.orders.show', $this->order));

    expect($this->order->fresh()->status)->toBe($expected)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::InCart]);
})->with([
    'cancel' => ['cancel', OrderStatus::Cancelled],
    'fail' => ['fail', OrderStatus::Failed],
]);

it('still completes when a cancel page hides a payment that went through', function () {
    $payment = sslInitiate();
    sslApis($payment); // transaction query says VALID

    $this->post(route('payments.return', ['sslcommerz', 'cancel']), ['tran_id' => $payment->gateway_transaction_id]);

    expect($this->order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('queues IPNs on the payments queue and answers at once', function () {
    Queue::fake();
    $payment = sslInitiate();

    $this->post(route('payments.webhook', 'sslcommerz'), ['tran_id' => $payment->gateway_transaction_id, 'val_id' => 'VAL1', 'status' => 'VALID'])
        ->assertOk();

    Queue::assertPushedOn('payments', ProcessGatewayWebhook::class);
});

it('processes an IPN job into a paid order', function () {
    $payment = sslInitiate();
    sslApis($payment);

    ProcessGatewayWebhook::dispatchSync('sslcommerz', ['tran_id' => $payment->gateway_transaction_id, 'val_id' => 'VAL1', 'status' => 'VALID']);

    expect($this->order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('rejects callbacks for unknown or disabled gateways', function () {
    $this->post(route('payments.return', ['nope', 'success']))->assertNotFound();
    $this->post(route('payments.webhook', 'bkash'))->assertNotFound();
});

it('writes gateway traffic to the payments log without secrets', function () {
    $payment = sslInitiate();
    sslApis($payment);
    $this->gateway->verify($payment);

    $log = collect(glob(storage_path('logs/payments*.log')))->map(fn ($file) => file_get_contents($file))->implode("\n");

    expect($log)->toContain('[sslcommerz]')->not->toContain('super-secret-pass');
});
