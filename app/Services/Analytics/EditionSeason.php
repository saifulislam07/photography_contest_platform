<?php

namespace App\Services\Analytics;

use App\Enums\EditionPhase;
use App\Models\Edition;
use App\Services\Notifications\EditionMoments;
use Carbon\CarbonImmutable;

/**
 * The time frame analytics use for an edition: its season runs from the announcement
 * (or the opening of entries) to the entry deadline. Registrations and visitors on
 * those days count for the edition; orders and entries always belong to their edition.
 * Days are the edition's local days.
 */
class EditionSeason
{
    public function __construct(private readonly EditionMoments $moments)
    {
        //
    }

    public function startsAt(Edition $edition): CarbonImmutable
    {
        $edition->loadMissing('phaseWindows');
        $start = $this->moments->start($edition, EditionPhase::Announced) ?? $this->moments->opensAt($edition) ?? $edition->created_at;

        return CarbonImmutable::instance($start ?? now());
    }

    public function deadline(Edition $edition): ?CarbonImmutable
    {
        $edition->loadMissing('phaseWindows');
        $deadline = $this->moments->deadline($edition);

        return $deadline ? CarbonImmutable::instance($deadline) : null;
    }

    /**
     * The end of the season: the deadline, or now while entries are still open.
     */
    public function endsAt(Edition $edition): CarbonImmutable
    {
        $deadline = $this->deadline($edition);

        return $deadline !== null && $deadline->isPast() ? $deadline : CarbonImmutable::now();
    }

    /**
     * The edition's local date of a UTC moment.
     */
    public function localDate(Edition $edition, CarbonImmutable $utc): string
    {
        return $utc->setTimezone($edition->timezone)->toDateString();
    }

    /**
     * Seconds to add to a UTC timestamp for the edition's local time, as used in SQL
     * (DATE(col + INTERVAL n SECOND)). Taken at the season's middle; editions run in
     * one season, so a daylight-saving switch moves at most an hour's orders by a day.
     */
    public function offsetSeconds(Edition $edition): int
    {
        $start = $this->startsAt($edition);
        $middle = $start->addSeconds(intdiv($this->endsAt($edition)->getTimestamp() - $start->getTimestamp(), 2));

        return $middle->setTimezone($edition->timezone)->getOffset();
    }
}
