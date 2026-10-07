<?php

namespace App\Actions\Voting;

use App\Models\Edition;
use App\Models\PublicVotingRound;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a People's Choice round. Once it has opened, the pool, the
 * opening date and the votes per voter are fixed; the name, texts, closing date,
 * display options and prize can still change. Changes are logged on the model.
 */
class SaveVotingRound
{
    /** What can change after the round opened. */
    private const LIVE_FIELDS = ['name', 'description', 'closes_at', 'show_live_counts', 'show_photographers', 'prize_id'];

    /**
     * @param  array<string, mixed>  $data  validated (VotingRoundRequest::roundData)
     *
     * @throws ValidationException
     */
    public function handle(Edition $edition, ?PublicVotingRound $round, array $data): PublicVotingRound
    {
        $round ??= new PublicVotingRound;

        if ($round->exists && ! $round->isEditable()) {
            $data = array_intersect_key($data, array_flip(self::LIVE_FIELDS));

            if ($data['closes_at'] === null || $data['closes_at']->isPast()) {
                throw ValidationException::withMessages(['closes_at' => __('An opened vote needs a closing date in the future.')]);
            }
        }

        $round->fill($data);
        $round->edition_id = $edition->id;
        $round->save(); // logged by the model (LogsActivity, log "voting"), caused by the signed-in staff member

        return $round;
    }
}
