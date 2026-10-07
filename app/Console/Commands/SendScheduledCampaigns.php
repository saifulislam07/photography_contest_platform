<?php

namespace App\Console\Commands;

use App\Actions\Marketing\StartCampaign;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use Illuminate\Console\Command;

/**
 * Every minute (Phase 24): starts newsletter campaigns whose time has come.
 */
class SendScheduledCampaigns extends Command
{
    protected $signature = 'campaigns:send';

    protected $description = 'Start newsletter campaigns that are scheduled for now or earlier';

    public function handle(StartCampaign $start): int
    {
        Campaign::query()->where('status', CampaignStatus::Scheduled->value)->where('scheduled_at', '<=', now())->get()
            ->each(function (Campaign $campaign) use ($start) {
                if ($start->handle($campaign)) {
                    $this->info("Started “{$campaign->name}”");
                }
            });

        return self::SUCCESS;
    }
}
