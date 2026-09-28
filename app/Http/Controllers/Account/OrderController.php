<?php

namespace App\Http\Controllers\Account;

use App\Actions\Orders\ReleaseOrder;
use App\Data\Money;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The entrant's orders: payment result page and payments history.
 */
class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        seo()->title(__('Payments'))->noindex();

        return Inertia::render('User/Payments', [
            'orders' => Order::query()
                ->where('user_id', $user->id)
                ->withCount('items')
                ->with('payments', 'invoices')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (Order $order) => $this->summary($order))
                ->all(),
        ]);
    }

    public function show(Request $request, Order $order): Response
    {
        abort_unless($order->isOwnedBy($request->user()), 404);

        $order->load('items.entry.category', 'payments', 'invoices');

        seo()->title(__('Order :number', ['number' => $order->number]))->noindex();

        return Inertia::render('User/OrderResult', [
            'order' => [
                ...$this->summary($order),
                'lines' => $order->price_snapshot['lines'] ?? [],
                'discounts' => $order->price_snapshot['discounts'] ?? [],
                'subtotal' => (new Money($order->subtotal, $order->currency))->format(),
                'entries' => $order->items->map(fn ($item) => [
                    'code' => $item->entry?->code,
                    'title' => $item->entry?->title,
                    'category' => $item->entry?->category?->name,
                    'amount' => (new Money($item->amount, $order->currency))->format(),
                ])->all(),
            ],
        ]);
    }

    public function cancel(Request $request, Order $order, ReleaseOrder $release): RedirectResponse
    {
        abort_unless($order->isOwnedBy($request->user()), 404);

        $release->handle($order, OrderStatus::Cancelled);

        return to_route('account.cart')->with('status', 'order-cancelled');
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Order $order): array
    {
        /** @var Payment|null $payment */
        $payment = $order->payments->first();

        return [
            'number' => $order->number,
            'status' => $order->status->value,
            'statusLabel' => __($order->status->label()),
            'total' => (new Money($order->total, $order->currency))->format(),
            'discount' => $order->discount > 0 ? (new Money($order->discount, $order->currency))->format() : null,
            'entries' => $order->items_count ?? $order->items->count(),
            'createdAt' => $order->created_at?->toIso8601ZuluString(),
            'paidAt' => $order->paid_at?->toIso8601ZuluString(),
            'expiresAt' => $order->expires_at?->toIso8601ZuluString(),
            'invoices' => $order->invoices->map(fn ($invoice) => [
                'number' => $invoice->number,
                'type' => $invoice->type->label(),
                'ready' => $invoice->path !== null,
                'url' => route('account.invoices.download', $invoice),
            ])->values()->all(),
            'refunded' => $order->refundedAmount() > 0 ? (new Money($order->refundedAmount(), $order->currency))->format() : null,
            'gateway' => $payment ? (string) config("payments.gateways.{$payment->gateway}.label", $payment->gateway) : ($order->total === 0 ? __('No payment needed') : null),
        ];
    }
}
