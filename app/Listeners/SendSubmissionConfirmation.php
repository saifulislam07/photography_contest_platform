<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Mail\EntriesSubmitted;
use Illuminate\Support\Facades\Mail;

/**
 * Every completed order (paid or free) confirms which entries were submitted.
 */
class SendSubmissionConfirmation
{
    public function handle(OrderPaid $event): void
    {
        $order = $event->order->loadMissing('user');

        Mail::to($order->user)->queue(new EntriesSubmitted($order));
    }
}
