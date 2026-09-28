<?php

namespace App\Listeners;

use App\Actions\Billing\IssueInvoice;
use App\Events\OrderPaid;

/**
 * Every paid order gets an invoice; the PDF and the "payment received" email
 * follow on the queue (App\Jobs\RenderInvoice).
 */
class IssueInvoiceForPaidOrder
{
    public function __construct(private readonly IssueInvoice $issue)
    {
        //
    }

    public function handle(OrderPaid $event): void
    {
        $this->issue->handle($event->order);
    }
}
