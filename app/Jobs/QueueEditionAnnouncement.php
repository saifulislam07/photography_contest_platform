<?php

namespace App\Jobs;

use App\Models\Edition;
use App\Models\EmailSuppression;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Collects the announcement audience — confirmed notify-me requests and active
 * newsletter subscribers, one entry per address — and splits it into batches.
 */
class QueueEditionAnnouncement implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Edition $edition)
    {
        $this->onQueue('mail');
    }

    public function handle(): void
    {
        /** @var array<string, string> $recipients email => locale */
        $recipients = [];

        NotifyRequest::query()->confirmed()->select(['id', 'email', 'locale'])
            ->lazyById(1000)
            ->each(function (NotifyRequest $request) use (&$recipients) {
                $recipients[$request->email] ??= (string) $request->locale;
            });

        NewsletterSubscriber::query()->active()->select(['id', 'email', 'locale'])
            ->lazyById(1000)
            ->each(function (NewsletterSubscriber $subscriber) use (&$recipients) {
                $recipients[$subscriber->email] ??= (string) $subscriber->locale;
            });

        $suppressed = EmailSuppression::query()->whereIn('email', array_keys($recipients))->pluck('email')->all();
        $recipients = array_diff_key($recipients, array_flip($suppressed));

        foreach (array_chunk($recipients, max(1, (int) config('notifications.announcement_batch_size', 200)), true) as $batch) {
            SendEditionAnnouncementBatch::dispatch($this->edition, $batch);
        }
    }
}
