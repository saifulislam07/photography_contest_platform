<?php

namespace App\Events;

use App\Models\Edition;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired once, when an edition's results are published (the embargo lifts).
 * StartResultsFollowUps queues the results emails and the certificates.
 */
class ResultsPublished
{
    use Dispatchable, SerializesModels;

    public function __construct(public Edition $edition)
    {
        //
    }
}
