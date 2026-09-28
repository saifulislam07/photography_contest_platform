<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Payment confirmation with the invoice PDF attached.
 */
class PaymentReceived extends TemplateMailable
{
    public function __construct(public Invoice $invoice)
    {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return 'payment.received';
    }

    public function variables(): array
    {
        $order = $this->invoice->order;

        return [
            'name' => $order->user->name,
            'order_number' => $order->number,
            'total' => $order->totalMoney()->format(),
            'entry_count' => $order->items()->count(),
            'order_url' => route('account.orders.show', $order),
        ];
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->invoice->path
            ? [Attachment::fromStorageDisk($this->invoice->disk, $this->invoice->path)->as($this->invoice->filename())->withMime('application/pdf')]
            : [];
    }
}
