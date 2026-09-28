<?php

require_once __DIR__.'/PaymentTestSupport.php';

use App\Actions\Orders\Checkout;
use App\Enums\CartStatus;
use App\Enums\CouponType;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Events\OrderPaid;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\CouponReservation;
use App\Models\Entry;
use App\Models\FeeTier;
use App\Models\Order;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config(['payments.gateways.fake.enabled' => true]);
    $this->edition = paymentEdition();
    [$this->user, $this->cart, $this->entries] = cartWithEntries($this->edition);
    $this->checkout = app(Checkout::class);
});

it('locks the price into a pending order and holds the entries', function () {
    $this->travelTo(now()->startOfMinute());

    $order = $this->checkout->handle($this->user, $this->edition);

    expect($order->number)->toBe('PC27-000001')
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and($order->currency)->toBe('BDT')
        ->and($order->total)->toBe(200000)
        ->and($order->price_snapshot['total']['formatted'])->toBe('BDT 2,000')
        ->and((int) $order->items()->sum('amount'))->toBe(200000)
        ->and($order->expires_at->equalTo(now()->addMinutes(60)))->toBeTrue()
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::PendingPayment]);
});

it('numbers orders sequentially and replaces an unfinished checkout', function () {
    $first = $this->checkout->handle($this->user, $this->edition);
    $second = $this->checkout->handle($this->user, $this->edition);

    expect($second->number)->toBe('PC27-000002')
        ->and($first->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and(Order::query()->where('status', OrderStatus::Pending)->count())->toBe(1);
});

it('re-validates entries and refuses a changed cart', function () {
    $this->entries[0]->forceFill(['editing_declaration_accepted' => false])->save();

    expect(fn () => $this->checkout->handle($this->user, $this->edition))->toThrow(ValidationException::class);
    expect(Order::count())->toBe(0)->and($this->entries[1]->fresh()->status)->toBe(EntryStatus::InCart);
});

it('refuses an empty cart', function () {
    $this->cart->items()->delete();

    expect(fn () => $this->checkout->handle($this->user, $this->edition))->toThrow(ValidationException::class);
});

it('prices the cart again at checkout', function () {
    FeeTier::query()->update(['prices' => json_encode(['USD' => ['first_entry' => 2000], 'BDT' => ['first_entry' => 50000]])]);

    expect($this->checkout->handle($this->user, $this->edition)->total)->toBe(100000);
});

it('reserves the coupon until the order expires', function () {
    $coupon = Coupon::factory()->for($this->edition)->create(['code' => 'TEN', 'type' => CouponType::Percent, 'value' => 10, 'max_uses' => 1]);
    $this->cart->update(['coupon_code' => 'TEN']);

    $order = $this->checkout->handle($this->user, $this->edition);

    expect($order->discount)->toBe(20000)
        ->and($order->coupon_id)->toBe($coupon->id)
        ->and(CouponReservation::sole()->expires_at->equalTo($order->expires_at))->toBeTrue();
});

it('completes zero-total orders at once through the normal completion path', function () {
    Event::fake([OrderPaid::class]);
    Coupon::factory()->for($this->edition)->create(['code' => 'FREE', 'type' => CouponType::FreeEntries, 'value' => 5]);
    $this->cart->update(['coupon_code' => 'FREE']);

    $order = $this->checkout->handle($this->user, $this->edition);

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->total)->toBe(0)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::Submitted])
        ->and(Entry::query()->whereNull('submitted_at')->count())->toBe(0)
        ->and($this->cart->fresh()->status)->toBe(CartStatus::CheckedOut)
        ->and(CouponRedemption::sole()->amount)->toBe(200000)
        ->and(CouponReservation::count())->toBe(0);
    Event::assertDispatchedTimes(OrderPaid::class, 1);
});

it('sends the entrant to the chosen gateway', function () {
    $this->actingAs($this->user)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
        ->post(route('account.checkout'), ['gateway' => 'fake'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('payments.fake.show', Order::sole()->payments()->sole()->gateway_transaction_id));
});

it('refuses unknown or unsuitable gateways and does not leave an order behind', function () {
    $this->actingAs($this->user)->post(route('account.checkout'), ['gateway' => 'sslcommerz'])->assertSessionHasErrors('gateway');

    expect(Order::sole()->status)->toBe(OrderStatus::Cancelled)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::InCart]);
});

it('shows gateways for the cart currency and the pending order in the cart', function () {
    $this->actingAs($this->user)->get(route('account.cart'))
        ->assertInertia(fn ($page) => $page->where('gateways.0.key', 'fake')->where('pendingOrder', null)->where('checkoutEnabled', true));

    $order = $this->checkout->handle($this->user, $this->edition);

    $this->get(route('account.cart'))->assertInertia(fn ($page) => $page->where('pendingOrder.number', $order->number));

    $this->post(route('account.orders.cancel', $order))->assertRedirect(route('account.cart'));
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('keeps checkout closed outside the entry periods', function () {
    FeeTier::query()->delete();

    $this->actingAs($this->user)->post(route('account.checkout'), ['gateway' => 'fake'])->assertSessionHasErrors('cart');
    expect(Order::count())->toBe(0);
});
