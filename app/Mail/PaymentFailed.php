<?php

namespace App\Mail;

use App\Models\Order;

/**
 * The gateway declined the payment; the entries are back in the cart.
 */
class PaymentFailed extends TemplateMailable
{
    public function __construct(public Order $order)
    {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return 'payment.failed';
    }

    public function variables(): array
    {
        return [
            'name' => $this->order->user->name,
            'order_number' => $this->order->number,
            'total' => $this->order->totalMoney()->format(),
            'retry_url' => route('account.cart'),
        ];
    }
}
