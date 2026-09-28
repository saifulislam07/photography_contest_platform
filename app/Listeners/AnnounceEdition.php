<?php

namespace App\Listeners;

use App\Enums\EditionPhase;
use App\Events\EditionPhaseChanged;
use App\Jobs\QueueEditionAnnouncement;

/**
 * When an edition becomes "announced", email the notify-me list and newsletter
 * subscribers (in batches, on the mail queue).
 */
class AnnounceEdition
{
    public function handle(EditionPhaseChanged $event): void
    {
        if ($event->to === EditionPhase::Announced) {
            QueueEditionAnnouncement::dispatch($event->edition);
        }
    }
}
