<?php

namespace App\Data;

use App\Enums\VoteOutcome;
use App\Models\PublicVote;

/**
 * The result of using a vote confirmation link.
 */
final readonly class VoteConfirmation
{
    public function __construct(
        public VoteOutcome $outcome,
        public ?PublicVote $vote = null,
    ) {
        //
    }
}
