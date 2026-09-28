<?php

require_once __DIR__.'/PaymentTestSupport.php';

use App\Actions\Billing\IssueInvoice;
use App\Actions\Billing\IssueRefund;
use App\Actions\Orders\Checkout;
use App\Actions\Orders\HandleGatewayResult;
use App\Data\GatewayResult;
use App\Enums\EntryStatus;
use App\Enums\InvoiceType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Jobs\RenderInvoice;
use App\Mail\PaymentFailed;
use App\Mail\PaymentReceived;
use App\Mail\RefundProcessed;
use App\Models\Entry;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Billing\InvoiceNumbers;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\Gateways\FakeGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config(['payments.gateways.fake.enabled' => true]);
    Storage::fake('local');
    Mail::fake();

    $this->edition = paymentEdition();
    [$this->user] = cartWithEntries($this->edition);
    $this->finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();
});

/**
 * A paid order through the fake gateway.
 */
function paidOrder(): Order
{
    $order = app(Checkout::class)->handle(test()->user, test()->edition);
    app(GatewayManager::class)->get('fake')->initiate($order);
    $payment = Payment::query()->latest('id')->firstOrFail();
    $payment->forceFill(['raw_response' => ['fake_decision' => 'approve']])->save();
    app(HandleGatewayResult::class)->handle(app(GatewayManager::class)->get('fake')->verify($payment));

    return $order->fresh();
}

// --- Invoices -----------------------------------------------------------------

it('issues an invoice with a PDF and emails it when an order is paid', function () {
    $order = paidOrder();
    $invoice = Invoice::sole();

    expect($invoice->type)->toBe(InvoiceType::Invoice)
        ->and($invoice->number)->toBe('INV-'.now()->format('Y').'-000001')
        ->and($invoice->amount)->toBe($order->total)
        ->and($invoice->path)->not->toBeNull();
    Storage::disk('local')->assertExists($invoice->path);
    expect(Storage::disk('local')->get($invoice->path))->toStartWith('%PDF');

    Mail::assertQueued(PaymentReceived::class, fn (PaymentReceived $mail) => $mail->hasTo($this->user->email)
        && count($mail->attachments()) === 1);
});

it('never issues two invoices for one order', function () {
    $order = paidOrder();

    app(IssueInvoice::class)->handle($order);

    expect(Invoice::count())->toBe(1);
});

it('numbers invoices without gaps, also when a transaction rolls back', function () {
    $numbers = app(InvoiceNumbers::class);
    $year = now()->format('Y');

    $first = DB::transaction(fn () => $numbers->next(InvoiceType::Invoice, now()));
    try {
        DB::transaction(function () use ($numbers) {
            $numbers->next(InvoiceType::Invoice, now());
            throw new RuntimeException('document creation failed');
        });
    } catch (RuntimeException) {
        // rolled back: the number is free again
    }
    $second = DB::transaction(fn () => $numbers->next(InvoiceType::Invoice, now()));
    $creditNote = DB::transaction(fn () => $numbers->next(InvoiceType::CreditNote, now()));

    expect([$first, $second, $creditNote])->toBe(["INV-{$year}-000001", "INV-{$year}-000002", "CN-{$year}-000001"]);
});

it('lets entrants download only their own invoices', function () {
    $invoice = paidOrder()->invoices()->sole();

    $this->actingAs($this->user)->get(route('account.invoices.download', $invoice))->assertOk()->assertDownload($invoice->filename());
    $this->actingAs(User::factory()->create())->get(route('account.invoices.download', $invoice))->assertNotFound();
});

it('shows invoices on the order and payments pages', function () {
    $order = paidOrder();

    $this->actingAs($this->user)->get(route('account.orders.show', $order))
        ->assertInertia(fn ($page) => $page->where('order.invoices.0.ready', true)->where('order.invoices.0.type', 'Invoice'));
});

// --- Refunds ------------------------------------------------------------------

it('refunds part of an order and issues a credit note', function () {
    $order = paidOrder();

    $refund = app(IssueRefund::class)->handle($order, 50000, 'Duplicate entry', $this->finance);

    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->gateway_refund_id)->toStartWith('FAKE-RF-')
        ->and($order->fresh()->status)->toBe(OrderStatus::PartiallyRefunded)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::Submitted]);

    $creditNote = Invoice::query()->where('type', InvoiceType::CreditNote)->sole();
    expect($creditNote->amount)->toBe(50000)->and($creditNote->refund_id)->toBe($refund->id);
    Mail::assertQueued(RefundProcessed::class);
});

it('withdraws the entries when everything is refunded', function () {
    $order = paidOrder();

    app(IssueRefund::class)->handle($order, 50000, 'First part', $this->finance);
    app(IssueRefund::class)->handle($order, 150000, 'The rest', $this->finance);

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and(Entry::query()->pluck('status')->unique()->all())->toBe([EntryStatus::Withdrawn])
        ->and(Entry::query()->whereNull('withdrawn_at')->count())->toBe(0)
        ->and(Invoice::query()->where('type', InvoiceType::CreditNote)->count())->toBe(2);
});

it('never refunds more than was paid', function () {
    $order = paidOrder();
    app(IssueRefund::class)->handle($order, 150000, 'Most of it', $this->finance);

    expect(fn () => app(IssueRefund::class)->handle($order, 60000, 'Too much', $this->finance))
        ->toThrow(ValidationException::class);
});

it('keeps the order unchanged when the gateway refuses the refund', function () {
    $order = paidOrder();
    $fake = Mockery::mock(FakeGateway::class)->makePartial();
    $fake->shouldReceive('refund')->andReturn(new GatewayResult(Payment::sole(), PaymentStatus::Failed, 'Card account closed'));
    $manager = Mockery::mock(GatewayManager::class);
    $manager->shouldReceive('get')->with('fake')->andReturn($fake);
    $this->app->instance(GatewayManager::class, $manager);

    $refund = app(IssueRefund::class)->handle($order, 50000, 'Try', $this->finance);

    expect($refund->status)->toBe(RefundStatus::Failed)
        ->and($refund->failure_reason)->toBe('Card account closed')
        ->and($order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('lets finance refund from the admin with a policy-window warning, not support', function () {
    $order = paidOrder();
    $this->travel(20)->days(); // past the 14-day window

    $this->actingAs($this->finance)->get(route('admin.orders.show', $order))
        ->assertOk()->assertSee('outside the refund policy window');

    $this->post(route('admin.orders.refund', $order), ['amount' => '500', 'reason' => 'Goodwill'])->assertSessionHas('status');
    expect($order->fresh()->status)->toBe(OrderStatus::PartiallyRefunded);

    $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();
    $this->actingAs($support)->post(route('admin.orders.refund', $order), ['amount' => '1', 'reason' => 'x'])->assertForbidden();
});

// --- Emails -------------------------------------------------------------------

it('emails a retry link when the gateway declines', function () {
    $order = app(Checkout::class)->handle($this->user, $this->edition);
    app(GatewayManager::class)->get('fake')->initiate($order);
    $payment = Payment::sole();
    $payment->forceFill(['raw_response' => ['fake_decision' => 'decline']])->save();

    app(HandleGatewayResult::class)->handle(app(GatewayManager::class)->get('fake')->verify($payment));

    Mail::assertQueued(PaymentFailed::class, fn (PaymentFailed $mail) => $mail->hasTo($this->user->email));
});

it('renders the payment emails', function () {
    $order = paidOrder();
    $invoice = Invoice::sole();

    expect((new PaymentReceived($invoice))->render())->toContain($order->number)
        ->and((new PaymentFailed($order))->render())->toContain(route('account.cart'));
});

// --- Admin orders -------------------------------------------------------------

it('lists and filters orders for finance', function () {
    $paid = paidOrder();

    $this->actingAs($this->finance)->get(route('admin.orders.index', ['status' => 'paid', 'country' => 'bd', 'q' => $paid->number]))
        ->assertOk()->assertSee($paid->number);
    $this->get(route('admin.orders.index', ['status' => 'failed']))->assertOk()->assertDontSee($paid->number);
    $this->get(route('admin.orders.show', $paid))->assertOk()->assertSee('fake_decision')->assertSee($paid->invoices()->sole()->number);
});

it('verifies open payments with the gateway from the admin', function () {
    Queue::fake([RenderInvoice::class]);
    $order = app(Checkout::class)->handle($this->user, $this->edition);
    app(GatewayManager::class)->get('fake')->initiate($order);
    Payment::sole()->forceFill(['raw_response' => ['fake_decision' => 'approve']])->save();

    $this->actingAs($this->finance)->post(route('admin.orders.verify', $order))->assertSessionHas('status');

    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
});
