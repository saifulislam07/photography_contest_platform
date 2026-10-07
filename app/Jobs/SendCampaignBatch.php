<?php

namespace App\Jobs;

use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\ReminderSend;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Queues one batch of a campaign. Each address is claimed in reminder_sends first
 * ("campaign:{id}"), so a retried batch never sends twice.
 */
class SendCampaignBatch implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, array{name: string|null, locale: string|null}>  $recipients  email => details
     */
    public function __construct(public readonly Campaign $campaign, public readonly array $recipients)
    {
        $this->onQueue('mail');
    }

    public function handle(): void
    {
        $locales = array_keys(config('contest.locales'));

        foreach ($this->recipients as $email => $recipient) {
            if (! ReminderSend::claim((string) $email, "campaign:{$this->campaign->id}")) {
                continue;
            }

            $locale = in_array($recipient['locale'], $locales, true) ? $recipient['locale'] : $locales[0];

            Mail::to((string) $email)->locale((string) $locale)
                ->queue(new CampaignMail($this->campaign, array_filter(['name' => $recipient['name']])));
        }
    }
}
