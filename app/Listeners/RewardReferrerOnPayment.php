<?php

namespace App\Listeners;

use App\Actions\Marketing\RewardReferral;
use App\Events\OrderPaid;

/**
 * The referred account's first paid order earns the referrer their reward (Phase 24).
 */
class RewardReferrerOnPayment
{
    public function __construct(private readonly RewardReferral $reward)
    {
        //
    }

    public function handle(OrderPaid $event): void
    {
        $this->reward->handle($event->order);
    }
}
