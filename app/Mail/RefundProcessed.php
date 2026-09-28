<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Refund confirmation with the credit note PDF attached.
 */
class RefundProcessed extends TemplateMailable
{
    public function __construct(public Invoice $creditNote)
    {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return 'refund.processed';
    }

    public function variables(): array
    {
        $order = $this->creditNote->order;

        return [
            'name' => $order->user->name,
            'order_number' => $order->number,
            'amount' => $this->creditNote->money()->format(),
            'order_url' => route('account.orders.show', $order),
        ];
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
