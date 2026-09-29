<?php

namespace App\Actions\Results;

use App\Enums\ResultStage;
use App\Models\EntryResult;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Sets an entry's stage by hand (reason required), or clears the override.
 * Wins and honorable mentions come from awards, not from overrides.
 */
class OverrideResult
{
    /**
     * @throws ValidationException
     */
    public function handle(EntryResult $result, ?ResultStage $stage, ?string $reason, User $actor): EntryResult
    {
        if ($result->edition->resultsArePublished()) {
            throw ValidationException::withMessages(['stage' => __('Results are published and can no longer change.')]);
        }

        if ($stage === null) {
            $result->forceFill(['stage' => $result->computed_stage, 'override_reason' => null, 'overridden_by' => null, 'overridden_at' => null])->save();

            return $result;
        }

        if ($stage->atLeast(ResultStage::HonorableMention)) {
            throw ValidationException::withMessages(['stage' => __('Assign an award to make an entry a winner or an honorable mention.')]);
        }

        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => __('Give a reason for the override.')]);
        }

        $result->forceFill([
            'stage' => $stage,
            'override_reason' => trim((string) $reason),
            'overridden_by' => $actor->id,
            'overridden_at' => now(),
        ])->save();

        return $result;
    }
}
