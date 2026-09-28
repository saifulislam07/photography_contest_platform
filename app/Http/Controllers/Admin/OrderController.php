<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Billing\IssueRefund;
use App\Actions\Orders\HandleGatewayResult;
use App\Data\Money;
use App\Enums\OrderStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\GatewayManager;
use App\Settings\BillingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Orders for finance and support: list, detail with the payment / refund
 * timeline and redacted gateway data, manual verification and refunds.
 */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'gateway' => ['nullable', 'string', 'max:30'],
            'currency' => ['nullable', 'string', 'size:3'],
            'country' => ['nullable', 'string', 'size:2'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $orders = Order::query()
            ->with('user:id,name,email,country', 'payments:id,order_id,gateway,status')
            ->withCount('items')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['currency'] ?? null, fn ($query, $currency) => $query->where('currency', strtoupper($currency)))
            ->when($filters['gateway'] ?? null, fn ($query, $gateway) => $query->whereHas('payments', fn ($q) => $q->where('gateway', $gateway)))
            ->when($filters['country'] ?? null, fn ($query, $country) => $query->whereHas('user', fn ($q) => $q->where('country', strtoupper($country))))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('created_at', '<', CarbonImmutable::parse($to)->addDay()))
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($inner) => $inner
                ->where('number', 'like', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin::orders.index', [
            'orders' => $orders,
            'statuses' => collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => $s->label()])->all(),
            'gateways' => collect(array_keys((array) config('payments.gateways')))->mapWithKeys(fn ($key) => [$key => config("payments.gateways.{$key}.label", $key)])->all(),
            'totals' => Order::query()->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
                ->selectRaw('currency, sum(total) as total, count(*) as orders')->groupBy('currency')->get(),
        ]);
    }

    public function show(Order $order, BillingSettings $billing): View
    {
        $order->load('user.profile', 'items.entry.category', 'payments', 'refunds.requestedBy', 'invoices', 'coupon');

        $paid = $order->payments->first(fn ($payment) => $payment->status->value === 'succeeded');
        $refundable = max(0, ($paid->amount ?? 0)
            - (int) $order->refunds->whereIn('status', [RefundStatus::Succeeded, RefundStatus::Pending])->sum('amount'));

        return view('admin::orders.show', [
            'order' => $order,
            'money' => fn (int $amount) => (new Money($amount, $order->currency))->format(),
            'refundable' => $refundable,
            'refundWindowDays' => $billing->refund_window_days,
            'outsideRefundWindow' => $order->paid_at !== null && $order->paid_at->lt(now()->subDays($billing->refund_window_days)),
            'activity' => Activity::query()
                ->where(fn ($q) => $q->where('subject_type', $order->getMorphClass())->where('subject_id', $order->id))
                ->with('causer')->latest()->limit(50)->get(),
        ]);
    }

    /**
     * Ask the gateway about every open payment of the order now.
     */
    public function verify(Order $order, GatewayManager $gateways, HandleGatewayResult $apply): RedirectResponse
    {
        $checked = 0;

        foreach ($order->payments()->whereIn('status', ['initiated', 'pending'])->get() as $payment) {
            try {
                $apply->handle($gateways->get($payment->gateway)->verify($payment));
                $checked++;
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', "Could not verify with {$payment->gateway}: ".$e->getMessage());
            }
        }

        activity('orders')->performedOn($order)->event('verified')->log('Verified with gateway');

        return back()->with('status', $checked ? "Verified {$checked} payment(s): order is now ".$order->fresh()?->status->label().'.' : 'No open payments to verify.');
    }

    public function refund(Request $request, Order $order, IssueRefund $issue): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $refund = $issue->handle($order, Money::fromMajor((string) $data['amount'], $order->currency)->amount, $data['reason'], $user);

        return $refund->status === RefundStatus::Succeeded
            ? back()->with('status', 'Refund of '.$refund->money()->format().' completed. A credit note is on its way to the entrant.')
            : back()->with('error', 'The refund failed: '.$refund->failure_reason);
    }

    public function invoice(Invoice $invoice): StreamedResponse
    {
        abort_if($invoice->path === null, 404, 'The PDF is still being generated.');

        return Storage::disk($invoice->disk)->download($invoice->path, $invoice->filename());
    }
}
