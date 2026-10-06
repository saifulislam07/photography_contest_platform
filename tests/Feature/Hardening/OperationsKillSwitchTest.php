<?php

require_once __DIR__.'/../Payments/PaymentTestSupport.php';
require_once __DIR__.'/../Operations/OperationsTestSupport.php';

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\GatewayManager;
use App\Settings\OperationsSettings;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/*
 * Phase 20: Admin → Operations — pausing payment methods and the site-wide banner.
 */

beforeEach(function () {
    config(['payments.gateways.fake.enabled' => true]);
});

function pauseGateways(array $keys): void
{
    $settings = app(OperationsSettings::class);
    $settings->paused_gateways = $keys;
    $settings->save();
}

it('lets finance pause a payment method and logs it', function () {
    $finance = opsStaff(Role::Finance);

    $this->actingAs($finance)->get(route('admin.operations.edit'))
        ->assertOk()->assertSee('Payment methods')->assertSee('Test payment (no real money)')->assertSee('System health');

    $this->actingAs($finance)->put(route('admin.operations.payments'), ['paused' => ['fake']])
        ->assertRedirect()->assertSessionHas('status');

    expect(app(OperationsSettings::class)->paused_gateways)->toBe(['fake'])
        ->and(Activity::query()->where('log_name', 'operations')->sole()->properties['paused_gateways']['new'])->toBe(['fake']);

    // Only gateways that are switched on can be paused.
    $this->actingAs($finance)->put(route('admin.operations.payments'), ['paused' => ['made-up']])->assertSessionHasErrors('paused.0');
});

it('keeps the kill switches to the right roles', function () {
    $this->actingAs(opsStaff(Role::Support))->put(route('admin.operations.payments'), ['paused' => ['fake']])->assertForbidden();
    $this->actingAs(opsStaff(Role::Finance))->put(route('admin.operations.banner'), ['banner_level' => 'info'])->assertForbidden();
    $this->actingAs(opsStaff(Role::Judge))->get(route('admin.operations.edit'))->assertForbidden();
    $this->actingAs(opsStaff(Role::ContestManager))->get(route('admin.operations.edit'))->assertOk();
});

it('hides a paused method at checkout but keeps verifying payments already started', function () {
    $edition = paymentEdition();
    [$user] = cartWithEntries($edition);

    // A payment started before the outage …
    $this->actingAs($user)->post(route('account.checkout'), ['gateway' => 'fake']);
    $payment = Payment::sole();
    $this->post(route('payments.fake.decide', $payment->gateway_transaction_id), ['decision' => 'approve']);

    pauseGateways(['fake']);

    // … is still confirmed by the gateway's return call.
    $this->post(route('payments.return', ['fake', 'success']), ['tran_id' => $payment->gateway_transaction_id])
        ->assertRedirect(route('account.orders.show', $payment->order));
    expect($payment->fresh()->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Paid);

    expect(app(GatewayManager::class)->availableFor('BDT'))->toBe([])
        ->and(app(GatewayManager::class)->pausedFor('BDT'))->toBeTrue();
});

it('tells entrants to try again soon while every method for their currency is paused', function () {
    $edition = paymentEdition();
    [$user] = cartWithEntries($edition);
    pauseGateways(['fake']);

    $this->actingAs($user)->get(route('account.cart'))
        ->assertInertia(fn (Assert $page) => $page->where('gateways', [])->where('paymentsPaused', true));

    $this->actingAs($user)->post(route('account.checkout'), ['gateway' => 'fake'])->assertSessionHasErrors('gateway');
    expect(Order::sole()->status)->toBe(OrderStatus::Cancelled);

    pauseGateways([]);
    $this->actingAs($user)->get(route('account.cart'))
        ->assertInertia(fn (Assert $page) => $page->where('gateways.0.key', 'fake')->where('paymentsPaused', false));
});

it('shows the site banner on every page until it is switched off or expires', function () {
    $manager = opsStaff(Role::ContestManager);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('siteBanner', null));

    $this->actingAs($manager)->put(route('admin.operations.banner'), [
        'banner_enabled' => '1',
        'banner_message' => 'Deadline extended by 24 hours.',
        'banner_level' => 'warning',
        'banner_link_url' => 'https://example.com/news',
        'banner_link_label' => 'Details',
        'banner_ends_at' => now()->addHours(2)->format('Y-m-d\TH:i'),
    ])->assertRedirect()->assertSessionHasNoErrors();

    auth()->logout();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('siteBanner', [
        'message' => 'Deadline extended by 24 hours.',
        'level' => 'warning',
        'linkUrl' => 'https://example.com/news',
        'linkLabel' => 'Details',
    ]));

    // Staff see that a kill switch is on.
    $this->actingAs($manager)->get(route('admin.dashboard'))->assertSee('Site banner is showing');

    $this->travel(3)->hours();
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('siteBanner', null));
});

it('links the banner to a page of the site or a web address only', function () {
    $manager = opsStaff(Role::ContestManager);
    $banner = fn (string $link) => ['banner_enabled' => '1', 'banner_message' => 'Hi', 'banner_level' => 'info', 'banner_link_url' => $link];

    $this->actingAs($manager)->put(route('admin.operations.banner'), $banner('/fees-and-deadlines'))->assertSessionHasNoErrors();
    $this->actingAs($manager)->put(route('admin.operations.banner'), $banner('https://example.com/news'))->assertSessionHasNoErrors();

    foreach (['javascript:alert(1)', '//evil.example', 'fees'] as $bad) {
        $this->actingAs($manager)->put(route('admin.operations.banner'), $banner($bad))->assertSessionHasErrors('banner_link_url');
    }
});

it('requires a message to switch the banner on', function () {
    $this->actingAs(opsStaff(Role::ContestManager))
        ->put(route('admin.operations.banner'), ['banner_enabled' => '1', 'banner_message' => '', 'banner_level' => 'info'])
        ->assertSessionHasErrors('banner_message');

    $this->actingAs(opsStaff(Role::ContestManager))
        ->put(route('admin.operations.banner'), ['banner_enabled' => '1', 'banner_message' => 'Hi', 'banner_level' => 'loud'])
        ->assertSessionHasErrors('banner_level');
});
