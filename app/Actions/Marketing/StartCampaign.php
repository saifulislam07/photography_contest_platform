<?php

namespace App\Actions\Marketing;

use App\Enums\CampaignStatus;
use App\Jobs\DispatchCampaign;
use App\Models\Campaign;

/**
 * Moves a due scheduled campaign to "sending" and queues it — atomically, so the
 * every-minute scheduler and a "send now" click can never start it twice.
 */
class StartCampaign
{
    public function handle(Campaign $campaign): bool
    {
        $claimed = Campaign::query()->whereKey($campaign->id)->where('status', CampaignStatus::Scheduled->value)
            ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now()))
            ->update(['status' => CampaignStatus::Sending->value, 'started_at' => now(), 'updated_at' => now()]);

        if ($claimed === 0) {
            return false;
        }

        activity('marketing')->performedOn($campaign)->event('campaign_started')->log("Campaign “{$campaign->name}” started");
        DispatchCampaign::dispatch($campaign->fresh() ?? $campaign);

        return true;
    }
}
