<?php

namespace App\Data;

/**
 * One entry's place in a round's result.
 */
final readonly class RankedEntry
{
    /**
     * @param  float|null  $score  null when no judge scored it yet
     * @param  int  $judges  judges who scored it
     * @param  int  $missing  assigned judges who have not scored it
     * @param  int|null  $tieGroup  shared by entries with the same score (null when unique)
     */
    public function __construct(
        public int $entryId,
        public ?float $score,
        public int $judges,
        public int $missing,
        public int $flags,
        public int $rank,
        public ?int $tieGroup,
    ) {
        //
    }
}
