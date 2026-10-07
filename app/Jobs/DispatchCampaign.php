<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Services\Marketing\CampaignAudience;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Starts a campaign (Phase 24): works out the final audience and splits it into
 * batches on the mail queue. The `mail` rate limiter paces the actual sending; every
 * address is claimed once per campaign, so a retried job never mails anyone twice.
 */
class DispatchCampaign implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public readonly Campaign $campaign)
    {
        $this->onQueue('mail');
    }

    public function handle(CampaignAudience $audience): void
    {
        $campaign = $this->campaign->fresh();

        if ($campaign === null || $campaign->status !== CampaignStatus::Sending) {
            return; // cancelled meanwhile
        }

        $recipients = $audience->recipients($campaign);

        foreach ($recipients->chunk(max(1, (int) config('notifications.announcement_batch_size', 200))) as $batch) {
            SendCampaignBatch::dispatch($campaign, $batch->all());
        }

        $campaign->forceFill(['recipients' => $recipients->count(), 'status' => CampaignStatus::Sent, 'finished_at' => now()])->save();
    }
}
