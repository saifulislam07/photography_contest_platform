<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Payment confirmation with the invoice PDF attached.
 * Phase 12 turns this into an admin-editable template.
 */
class PaymentReceived extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $invoice)
    {
        $this->onQueue('mail');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Payment received — order :number', ['number' => $this->invoice->order->number]));
    }

    public function content(): Content
    {
        $order = $this->invoice->order;

        return new Content(markdown: 'mail.payment-received', with: [
            'order' => $order,
            'entries' => $order->items()->count(),
            'total' => $order->totalMoney()->format(),
            'orderUrl' => route('account.orders.show', $order),
        ]);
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
