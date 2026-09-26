<?php

namespace App\Actions\Editions;

use App\Enums\EditionPhase;
use App\Models\Edition;
use App\Models\User;

/**
 * Pins an edition to a phase regardless of its dates. The scheduler keeps the
 * forced phase until ClearForcedEditionPhase runs.
 */
class ForceEditionPhase
{
    public function __construct(private readonly SyncEditionPhase $syncPhase)
    {
        //
    }

    public function handle(Edition $edition, EditionPhase $phase, User $by, string $reason): void
    {
        $edition->forceFill([
            'forced_phase' => $phase,
            'forced_by' => $by->id,
            'forced_at' => now(),
            'forced_reason' => $reason,
        ])->save();

        activity('editions')
            ->performedOn($edition)
            ->causedBy($by)
            ->event('phase_forced')
            ->withProperties(['phase' => $phase->value, 'reason' => $reason])
            ->log("Phase forced to {$phase->label()}");

        $this->syncPhase->handle($edition);
    }
}
