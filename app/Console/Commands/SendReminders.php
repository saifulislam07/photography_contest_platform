<?php

namespace App\Console\Commands;

use App\Actions\Notifications\SendAbandonedCartReminders;
use App\Actions\Notifications\SendDeadlineReminders;
use App\Actions\Notifications\SendPriceIncreaseReminders;
use App\Models\Edition;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Hourly: deadline and price-increase reminders for active editions, and
 * abandoned-cart emails. Safe to run any number of times (reminder_sends).
 */
#[Signature('reminders:send')]
#[Description('Queue due deadline, price-increase and abandoned-cart emails (scheduled hourly)')]
class SendReminders extends Command
{
    public function handle(SendDeadlineReminders $deadline, SendPriceIncreaseReminders $price, SendAbandonedCartReminders $carts): int
    {
        $now = now();
        $counts = ['deadline' => 0, 'price increase' => 0];

        Edition::query()->active()->with(['phaseWindows', 'feeTiers'])->get()
            ->each(function (Edition $edition) use ($deadline, $price, $now, &$counts) {
                $counts['deadline'] += $deadline->handle($edition, $now);
                $counts['price increase'] += $price->handle($edition, $now);
            });

        $counts['abandoned cart'] = $carts->handle($now);

        $this->info(collect($counts)->map(fn (int $n, string $type) => "{$type}: {$n}")->implode(', '));

        return self::SUCCESS;
    }
}
