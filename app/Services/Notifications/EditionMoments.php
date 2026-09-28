<?php

namespace App\Services\Notifications;

use App\Enums\EditionPhase;
use App\Models\Edition;
use App\Models\EditionPhaseWindow;
use Carbon\CarbonInterface;

/**
 * The dates reminders are built around: when entries open, when the price
 * goes up, when entries close — and how to show them in the edition's timezone.
 */
class EditionMoments
{
    public function start(Edition $edition, EditionPhase $phase): ?CarbonInterface
    {
        return $this->window($edition, $phase)?->starts_at;
    }

    /**
     * Entries close when the phase after "late" starts.
     */
    public function deadline(Edition $edition): ?CarbonInterface
    {
        return $this->start($edition, EditionPhase::Closed);
    }

    /**
     * When entries open (the first submission phase that is scheduled).
     */
    public function opensAt(Edition $edition): ?CarbonInterface
    {
        foreach ([EditionPhase::EarlyBird, EditionPhase::Regular, EditionPhase::Late] as $phase) {
            if ($start = $this->start($edition, $phase)) {
                return $start;
            }
        }

        return null;
    }

    public function format(Edition $edition, ?CarbonInterface $utc): string
    {
        return $utc === null ? '' : $edition->toLocal($utc)->translatedFormat('j F Y, H:i')." ({$edition->timezone})";
    }

    /**
     * "7 days", "48 hours" — how offsets are named in emails.
     */
    public function humanOffset(int $hours): string
    {
        return $hours >= 72 && $hours % 24 === 0
            ? trans_choice(':count day|:count days', intdiv($hours, 24))
            : trans_choice(':count hour|:count hours', $hours);
    }

    private function window(Edition $edition, EditionPhase $phase): ?EditionPhaseWindow
    {
        return $edition->phaseWindows->first(fn (EditionPhaseWindow $window) => $window->phase === $phase);
    }
}
