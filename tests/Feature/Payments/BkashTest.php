<?php

require_once __DIR__.'/PaymentTestSupport.php';

use App\Actions\Orders\Checkout;
use App\Data\Money;
use App\Enums\OrderStatus;
use App\Events\OrderPaid;
use App\Models\Payment;
use App\Services\Payments\GatewayManager;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

const BK = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

beforeEach(function () {
    config(['payments.gateways.bkash' => [
        ...config('payments.gateways.bkash'),
        'enabled' => true, 'sandbox' => true, 'app_key' => 'appkey', 'app_secret' => 'appsecret', 'username' => 'user', 'password' => 'pass',
    ]]);
    Cache::flush();

    $this->edition = paymentEdition();
    [$this->user] = cartWithEntries($this->edition);
    $this->order = app(Checkout::class)->handle($this->user, $this->edition);
    $this->gateway = app(GatewayManager::class)->get('bkash');
});

function bkashFakes(array $overrides = []): void
{
    Http::fake([
        BK.'/token/grant' => Http::response(['statusCode' => '0000', 'id_token' => 'GRANTED', 'refresh_token' => 'REFRESH-1', 'expires_in' => 3600]),
        BK.'/token/refresh' => Http::response(['statusCode' => '0000', 'id_token' => 'REFRESHED', 'refresh_token' => 'REFRESH-2', 'expires_in' => 3600]),
        BK.'/create' => Http::response(['statusCode' => '0000', 'paymentID' => 'TR0011ABC', 'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=TR0011ABC']),
        BK.'/execute' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'paymentID' => 'TR0011ABC', 'trxID' => 'TRX1', 'amount' => '2000.00', 'currency' => 'BDT']),
        BK.'/payment/status' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'paymentID' => 'TR0011ABC', 'trxID' => 'TRX1', 'amount' => '2000.00', 'currency' => 'BDT']),
        BK.'/payment/refund' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'refundTrxID' => 'RF1']),
        ...$overrides,
    ]);
}

it('grants a token once and caches it', function () {
    bkashFakes();

    expect($this->gateway->token())->toBe('GRANTED')->and($this->gateway->token())->toBe('GRANTED');
    Http::assertSentCount(1);
    Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('username', 'user') && $r['app_secret'] === 'appsecret');
});

it('refreshes an expired token with the refresh token', function () {
    bkashFakes();
    $this->gateway->token();

    $this->travel(59)->minutes(); // id_token cached for expires_in - 2 minutes
    expect($this->gateway->token())->toBe('REFRESHED');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/token/refresh') && $r['refresh_token'] === 'REFRESH-1');
});

it('falls back to a new grant when the refresh is refused', function () {
    bkashFakes([BK.'/token/refresh' => Http::response(['statusCode' => '2079', 'statusMessage' => 'Invalid refresh token'])]);
    $this->gateway->token();
    $this->travel(59)->minutes();

    expect($this->gateway->token())->toBe('GRANTED');
});

it('creates the payment and sends the entrant to bKash', function () {
    bkashFakes();

    $redirect = $this->gateway->initiate($this->order);

    expect($redirect->url)->toContain('paymentId=TR0011ABC')
        ->and(Payment::sole()->gateway_transaction_id)->toBe('TR0011ABC');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/create') && $r->hasHeader('Authorization', 'GRANTED') && $r['amount'] === '2000.00' && $r['currency'] === 'BDT');
});

it('executes on the success callback and completes the order', function () {
    bkashFakes();
    $this->gateway->initiate($this->order);

    $this->get(route('payments.return', ['bkash', 'success']).'?paymentID=TR0011ABC&status=success')
        ->assertRedirect(route('account.orders.show', $this->order));

    expect($this->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(Payment::sole()->raw_response['trxID'])->toBe('TRX1');
});

it('handles a duplicate callback through the status query, once', function () {
    Event::fake([OrderPaid::class]);
    bkashFakes();
    $this->gateway->initiate($this->order);
    $this->get(route('payments.return', ['bkash', 'success']).'?paymentID=TR0011ABC&status=success');

    // bKash refuses a second execute; the status query says Completed.
    Http::fake([BK.'/execute' => Http::response(['statusCode' => '2062', 'statusMessage' => 'The payment has already been completed'])]);
    $this->get(route('payments.return', ['bkash', 'success']).'?paymentID=TR0011ABC&status=success');

    expect($this->order->fresh()->status)->toBe(OrderStatus::Paid);
    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

it('does not complete when bKash reports another amount', function () {
    bkashFakes([BK.'/execute' => Http::response(['statusCode' => '0000', 'transactionStatus' => 'Completed', 'paymentID' => 'TR0011ABC', 'amount' => '1.00', 'currency' => 'BDT'])]);
    $this->gateway->initiate($this->order);

    $this->get(route('payments.return', ['bkash', 'success']).'?paymentID=TR0011ABC&status=success');

    expect($this->order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('releases the entries on cancel or failure', function (string $status, OrderStatus $expected) {
    bkashFakes();
    $this->gateway->initiate($this->order);

    $this->get(route('payments.return', ['bkash', 'success'])."?paymentID=TR0011ABC&status={$status}");

    expect($this->order->fresh()->status)->toBe($expected);
})->with([
    'cancel' => ['cancel', OrderStatus::Cancelled],
    'failure' => ['failure', OrderStatus::Failed],
]);

it('refunds through the refund API with the trxID', function () {
    bkashFakes();
    $this->gateway->initiate($this->order);
    $this->get(route('payments.return', ['bkash', 'success']).'?paymentID=TR0011ABC&status=success');

    $result = $this->gateway->refund(Payment::sole(), new Money(50000, 'BDT'));

    expect($result->status->value)->toBe('succeeded')->and($result->response['refund_id'])->toBe('RF1');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payment/refund') && $r['trxID'] === 'TRX1' && $r['amount'] === '500.00');
});
