<?php

namespace App\Events;

use App\Enums\EditionPhase;
use App\Models\Edition;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired whenever an edition's effective phase changes — by the scheduler or
 * by a forced override. Phase 12 listens to send "edition announced" emails.
 */
class EditionPhaseChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Edition $edition,
        public EditionPhase $from,
        public EditionPhase $to,
        public bool $forced,
    ) {
        //
    }
}
