<?php

namespace App\Actions\Marketing;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Marketing\CampaignAudience;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Schedules a campaign for a moment, or for now (it then starts at once). Refused for an
 * empty audience; the final audience is worked out again when it starts.
 */
class ScheduleCampaign
{
    public function __construct(
        private readonly CampaignAudience $audience,
        private readonly StartCampaign $start,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(Campaign $campaign, ?CarbonInterface $at, User $actor): Campaign
    {
        if (! $campaign->status->isEditable()) {
            throw ValidationException::withMessages(['schedule' => __('This campaign has already been sent or cancelled.')]);
        }

        if ($this->audience->count($campaign) === 0) {
            throw ValidationException::withMessages(['schedule' => __('Nobody in this segment can receive marketing email.')]);
        }

        $campaign->forceFill(['status' => CampaignStatus::Scheduled, 'scheduled_at' => $at ?? now()])->save();

        activity('marketing')->causedBy($actor)->performedOn($campaign)->event('campaign_scheduled')
            ->withProperties(['at' => $campaign->scheduled_at?->toIso8601String()])
            ->log("Campaign “{$campaign->name}” scheduled");

        if ($campaign->scheduled_at === null || ! $campaign->scheduled_at->isFuture()) {
            $this->start->handle($campaign);
        }

        return $campaign->refresh();
    }
}
