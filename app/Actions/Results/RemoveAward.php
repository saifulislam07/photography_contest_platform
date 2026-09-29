<?php

namespace App\Actions\Results;

use App\Models\Award;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Takes a prize back from an entry (before publishing only).
 */
class RemoveAward
{
    public function __construct(private readonly ComputeResults $compute)
    {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(Award $award, User $actor): void
    {
        $edition = $award->edition;

        if ($edition->resultsArePublished()) {
            throw ValidationException::withMessages(['award' => __('Results are published: awards can no longer be removed.')]);
        }

        activity('results')->causedBy($actor)->performedOn($edition)->event('award_removed')
            ->withProperties(['prize' => $award->prize_id, 'entry' => $award->entry_id])
            ->log("Award {$award->prize->title} removed");

        $award->delete();
        $this->compute->handle($edition);
    }
}
