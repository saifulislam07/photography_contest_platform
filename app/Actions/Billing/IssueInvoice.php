<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceType;
use App\Jobs\RenderInvoice;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Refund;
use App\Services\Billing\InvoiceNumbers;
use Illuminate\Support\Facades\DB;

/**
 * Issues the invoice of a paid order, or the credit note of a refund: takes the
 * next number and queues the PDF (which then emails it). Idempotent: a document
 * already issued for the order / refund is returned as is.
 */
class IssueInvoice
{
    public function __construct(private readonly InvoiceNumbers $numbers)
    {
        //
    }

    public function handle(Order $order, ?Refund $refund = null): Invoice
    {
        $type = $refund === null ? InvoiceType::Invoice : InvoiceType::CreditNote;

        [$invoice, $created] = DB::transaction(function () use ($order, $refund, $type) {
            // Lock the order so parallel listeners cannot issue two invoices.
            Order::query()->whereKey($order->id)->lockForUpdate()->first();

            $existing = Invoice::query()
                ->where('order_id', $order->id)
                ->where('type', $type)
                ->when($refund, fn ($query) => $query->where('refund_id', $refund?->id))
                ->first();

            if ($existing !== null) {
                return [$existing, false];
            }

            $invoice = new Invoice;
            $invoice->forceFill([
                'number' => $this->numbers->next($type, now()),
                'type' => $type,
                'order_id' => $order->id,
                'refund_id' => $refund?->id,
                'amount' => $refund->amount ?? $order->total,
                'currency' => $order->currency,
                'disk' => 'local',
                'issued_at' => now(),
            ])->save();

            return [$invoice, true];
        });

        if ($created) {
            RenderInvoice::dispatch($invoice)->afterCommit();
        }

        return $invoice;
    }
}
