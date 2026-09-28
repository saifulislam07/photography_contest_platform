<?php

namespace App\Jobs;

use App\Enums\InvoiceType;
use App\Mail\PaymentReceived;
use App\Mail\RefundProcessed;
use App\Models\Invoice;
use App\Services\Billing\InvoicePdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Makes the PDF of an invoice / credit note, then emails it to the entrant
 * (payment received / refund processed). Re-running does not email twice.
 */
class RenderInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly Invoice $invoice)
    {
        $this->onQueue((string) config('payments.queue', 'payments'));
    }

    public function handle(InvoicePdf $pdf): void
    {
        $firstRender = $this->invoice->path === null;
        $pdf->store($this->invoice);

        if (! $firstRender) {
            return;
        }

        $invoice = $this->invoice->load('order.user', 'refund');
        $to = $invoice->order->user;

        Mail::to($to)->queue($invoice->type === InvoiceType::Invoice
            ? new PaymentReceived($invoice)
            : new RefundProcessed($invoice));
    }
}
