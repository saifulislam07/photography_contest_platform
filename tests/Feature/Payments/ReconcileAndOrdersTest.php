<?php

require_once __DIR__.'/PaymentTestSupport.php';

use App\Actions\Orders\Checkout;
use App\Actions\Orders\CompleteOrder;
use App\Enums\CouponType;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Coupon;
use App\Models\CouponReservation;
use App\Models\Entry;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\GatewayManager;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['payments.gateways.fake.enabled' => true]);
    $this->edition = paymentEdition();
    [$this->user, $this->cart] = cartWithEntries($this->edition);
});

function fakePayment(?string $decision = null): Payment
{
    $order = app(Checkout::class)->handle(test()->user, test()->edition);
    app(GatewayManager::class)->get('fake')->initiate($order);
    $payment = Payment::query()->latest('id')->firstOrFail();

    if ($decision) {
        $payment->forceFill(['raw_response' => ['fake_decision' => $decision]])->save();
    }

    return $payment;
}

it('verifies open payments older than 15 minutes with the gateway', function () {
    $old = fakePayment('approve');
    $this->travel(16)->minutes();

    $this->artisan('payments:reconcile')->assertSuccessful();

    expect($old->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($old->fresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('leaves recent payments alone', function () {
    $recent = fakePayment('approve');
    $this->travel(5)->minutes();

    $this->artisan('payments:reconcile');

    expect($recent->order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('expires unpaid orders and gives the entries and coupon back', function () {
    Coupon::factory()->for($this->edition)->create(['code' => 'TEN', 'type' => CouponType::Percent, 'value' => 10]);
    $this->cart->update(['coupon_code' => 'TEN']);
    $payment = fakePayment();

    $this->travel(61)->minutes();
    $this->artisan('payments:reconcile');

    expect($payment->order->fresh()->status)->toBe(OrderStatus::Expired)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::InCart])
        ->and(CouponReservation::count())->toBe(0);
});

it('still accepts money that arrives after the order expired', function () {
    $payment = fakePayment();
    $this->travel(61)->minutes();
    $this->artisan('payments:reconcile');

    app(CompleteOrder::class)->handle($payment->order, $payment);

    expect($payment->order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::Submitted]);
});

it('runs the whole checkout with the test gateway', function () {
    $this->actingAs($this->user)->post(route('account.checkout'), ['gateway' => 'fake']);
    $payment = Payment::sole();

    $this->get(route('payments.fake.show', $payment->gateway_transaction_id))->assertOk()->assertSee('BDT 2,000');
    $this->post(route('payments.fake.decide', $payment->gateway_transaction_id), ['decision' => 'approve'])
        ->assertRedirect(route('payments.return', ['fake', 'success', 'tran_id' => $payment->gateway_transaction_id]));
    $this->post(route('payments.return', ['fake', 'success']), ['tran_id' => $payment->gateway_transaction_id])
        ->assertRedirect(route('account.orders.show', $payment->order));

    $this->get(route('account.orders.show', $payment->order))
        ->assertInertia(fn (Assert $page) => $page->component('User/OrderResult')->where('order.status', 'paid')->has('order.entries', 2));
    $this->get(route('account.payments'))
        ->assertInertia(fn (Assert $page) => $page->component('User/Payments')->where('orders.0.status', 'paid'));
    $this->get(route('account.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('entryCounts.submitted', 2));
});

it('hides the test gateway unless it is enabled', function () {
    config(['payments.gateways.fake.enabled' => false]);

    $this->get(route('payments.fake.show', 'anything'))->assertNotFound();
});

it('keeps orders private', function () {
    $payment = fakePayment();

    $this->actingAs(User::factory()->create())->get(route('account.orders.show', $payment->order))->assertNotFound();
    $this->post(route('account.orders.cancel', $payment->order))->assertNotFound();
});
