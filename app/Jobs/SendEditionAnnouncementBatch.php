<?php

namespace App\Jobs;

use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\ReminderSend;
use App\Services\Notifications\EditionMoments;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Queues the "edition announced" email for one batch. Each address is claimed in
 * reminder_sends first, so a retried batch or a re-announced edition never
 * mails anyone twice. The mail rate limiter paces the actual sending.
 */
class SendEditionAnnouncementBatch implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string>  $recipients  email => locale
     */
    public function __construct(public readonly Edition $edition, public readonly array $recipients)
    {
        $this->onQueue('mail');
    }

    public function handle(EditionMoments $moments): void
    {
        $edition = $this->edition->loadMissing('phaseWindows');
        $locales = array_keys(config('contest.locales'));

        $data = [
            'edition_name' => $edition->name,
            'opens_at' => $moments->format($edition, $moments->opensAt($edition)),
            'deadline' => $moments->format($edition, $moments->deadline($edition)),
            'edition_url' => route('home'),
        ];

        foreach ($this->recipients as $email => $locale) {
            if (! ReminderSend::claim($email, "announced:{$edition->id}")) {
                continue;
            }

            Mail::to($email)
                ->locale(in_array($locale, $locales, true) ? $locale : $locales[0])
                ->queue(new TemplateMail('edition.announced', $data));
        }
    }
}
