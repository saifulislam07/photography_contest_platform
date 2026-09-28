<?php

namespace App\Actions\Notifications;

use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\ReminderSend;
use App\Services\Notifications\EditionMoments;
use App\Services\Notifications\ReminderAudience;
use App\Services\Notifications\ReminderSchedule;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;

/**
 * "Entries close in 48 hours" at the offsets in config('notifications.reminders.deadline_offsets').
 * Each user gets each offset at most once (reminder_sends).
 */
class SendDeadlineReminders
{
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
        $edition->loadMissing('phaseWindows');
        $deadline = $this->moments->deadline($edition);

        if ($deadline === null || ! $edition->acceptsSubmissionsAt($now)) {
            return 0;
        }

        /** @var list<int> $offsets */
        $offsets = config('notifications.reminders.deadline_offsets', []);
        $offset = $this->schedule->dueOffset($deadline, $offsets, $now);

        if ($offset === null) {
            return 0;
        }

        $key = "deadline:{$edition->id}:{$offset}h";
        $sent = 0;

        foreach ($this->audience->for($edition) as $user) {
            if (! ReminderSend::claim($user->email, $key, $user->id)) {
                continue;
            }

            Mail::to($user)->queue(new TemplateMail('reminder.deadline', [
                'name' => $user->name,
                'edition_name' => $edition->name,
                'deadline' => $this->moments->format($edition, $deadline),
                'time_left' => $this->moments->humanOffset($offset),
                'draft_count' => (int) $user->getAttribute('unfinished_count'),
                'entries_url' => route('account.entries.index'),
                'cart_url' => route('account.cart'),
            ]));
            $sent++;
        }

        return $sent;
    }
}
