<?php

namespace App\Actions\Notifications;

use App\Enums\EditionPhase;
use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\FeeTier;
use App\Models\ReminderSend;
use App\Services\Notifications\EditionMoments;
use App\Services\Notifications\ReminderAudience;
use App\Services\Notifications\ReminderSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;

/**
 * "Fees go up in 24 hours" before the regular and late periods start, when the
 * edition has fees for that period (config('notifications.reminders.price_increase_offsets')).
 */
class SendPriceIncreaseReminders
{
    private const INCREASES = [EditionPhase::Regular, EditionPhase::Late];

    public function __construct(
        private readonly EditionMoments $moments,
        private readonly ReminderSchedule $schedule,
        private readonly ReminderAudience $audience,
    ) {
        //
    }

    /**
     * @return int emails queued
     */
    public function handle(Edition $edition, CarbonInterface $now): int
    {
        $edition->loadMissing(['phaseWindows', 'feeTiers']);

        if (! $edition->acceptsSubmissionsAt($now)) {
            return 0;
        }

        /** @var list<int> $offsets */
        $offsets = config('notifications.reminders.price_increase_offsets', []);
        $sent = 0;

        foreach (self::INCREASES as $phase) {
            $startsAt = $this->moments->start($edition, $phase);

            if ($startsAt === null || ! $edition->feeTiers->contains(fn (FeeTier $tier) => $tier->phase === $phase)) {
                continue;
            }

            $offset = $this->schedule->dueOffset($startsAt, $offsets, $now);

            if ($offset === null) {
                continue;
            }

            $key = "price:{$edition->id}:{$phase->value}:{$offset}h";

            foreach ($this->audience->for($edition) as $user) {
                if (! ReminderSend::claim($user->email, $key, $user->id)) {
                    continue;
                }

                Mail::to($user)->queue(new TemplateMail('reminder.price_increase', [
                    'name' => $user->name,
                    'edition_name' => $edition->name,
                    'increase_at' => $this->moments->format($edition, $startsAt),
                    'time_left' => $this->moments->humanOffset($offset),
                    'next_period' => $phase->label(),
                    'fees_url' => route('fees'),
                    'entries_url' => route('account.entries.index'),
                ]));
                $sent++;
            }
        }

        return $sent;
    }
}
