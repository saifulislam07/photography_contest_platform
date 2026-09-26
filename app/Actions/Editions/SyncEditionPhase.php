<?php

namespace App\Actions\Editions;

use App\Enums\EditionPhase;
use App\Events\EditionPhaseChanged;
use App\Models\Edition;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Recomputes an edition's effective phase (a forced phase wins over the dates)
 * and, when it changed, stores it, logs it and fires EditionPhaseChanged.
 */
class SyncEditionPhase
{
    public function handle(Edition $edition, ?CarbonInterface $now = null): EditionPhase
    {
        $now = CarbonImmutable::instance($now ?? now());

        $edition->load('phaseWindows');

        $from = $edition->current_phase;
        $to = $edition->effectivePhaseAt($now);

        if ($from === $to) {
            return $to;
        }

        $edition->forceFill(['current_phase' => $to])->save();

        activity('editions')
            ->performedOn($edition)
            ->event('phase_changed')
            ->withProperties([
                'from' => $from->value,
                'to' => $to->value,
                'forced' => $edition->isForced(),
                'at' => $now->toIso8601ZuluString(),
            ])
            ->log("Phase changed from {$from->label()} to {$to->label()}");

        EditionPhaseChanged::dispatch($edition, $from, $to, $edition->isForced());

        return $to;
    }
}
