<?php

namespace App\Actions\Editions;

use App\Models\Edition;
use App\Models\User;

/**
 * Removes a forced phase so the dates drive the edition again.
 */
class ClearForcedEditionPhase
{
    public function __construct(private readonly SyncEditionPhase $syncPhase)
    {
        //
    }

    public function handle(Edition $edition, User $by): void
    {
        if (! $edition->isForced()) {
            return;
        }

        $previous = $edition->forced_phase;

        $edition->forceFill([
            'forced_phase' => null,
            'forced_by' => null,
            'forced_at' => null,
            'forced_reason' => null,
        ])->save();

        activity('editions')
            ->performedOn($edition)
            ->causedBy($by)
            ->event('phase_force_cleared')
            ->withProperties(['previous' => $previous?->value])
            ->log('Forced phase cleared');

        $this->syncPhase->handle($edition);
    }
}
