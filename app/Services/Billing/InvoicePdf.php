<?php

namespace App\Services\Billing;

use App\Enums\InvoiceType;
use App\Models\Invoice;
use App\Settings\BillingSettings;
use App\Settings\GeneralSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Renders an invoice / credit note PDF and stores it on the private disk.
 */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('order.user', 'order.items.entry.category', 'order.payments', 'refund');
        $order = $invoice->order;
        $payment = $order->payments->first(fn ($payment) => $payment->status->value === 'succeeded');

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'order' => $order,
            'isCreditNote' => $invoice->type === InvoiceType::CreditNote,
            'billing' => app(BillingSettings::class),
            'siteName' => app(GeneralSettings::class)->site_name,
            'paymentMethod' => $payment
                ? (string) config("payments.gateways.{$payment->gateway}.label", $payment->gateway)
                : __('No payment needed (fee waiver)'),
            'transaction' => $payment?->gateway_transaction_id,
        ])->setPaper('a4')->output();
    }

    public function store(Invoice $invoice): string
    {
        $path = 'invoices/'.$invoice->issued_at->format('Y').'/'.$invoice->filename();
        Storage::disk($invoice->disk)->put($path, $this->render($invoice));
        $invoice->forceFill(['path' => $path])->save();

        return $path;
    }
}
