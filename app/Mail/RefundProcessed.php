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
 * Refund confirmation with the credit note PDF attached.
 * Phase 12 turns this into an admin-editable template.
 */
class RefundProcessed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Invoice $creditNote)
    {
        $this->onQueue('mail');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Refund processed — order :number', ['number' => $this->creditNote->order->number]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.refund-processed', with: [
            'order' => $this->creditNote->order,
            'amount' => $this->creditNote->money()->format(),
            'orderUrl' => route('account.orders.show', $this->creditNote->order),
        ]);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->creditNote->path
            ? [Attachment::fromStorageDisk($this->creditNote->disk, $this->creditNote->path)->as($this->creditNote->filename())->withMime('application/pdf')]
            : [];
    }
}
