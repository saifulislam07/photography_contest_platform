<?php

namespace App\Actions\Voting;

use App\Data\VoteConfirmation;
use App\Enums\EntryStatus;
use App\Enums\VoteOutcome;
use App\Jobs\ScanVotes;
use App\Models\PublicVote;
use App\Models\PublicVotingEntry;
use App\Services\Voting\VoterFingerprint;
use App\Services\Voting\VoteTally;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The voter used the emailed link: the vote counts from now on — unless voting has
 * closed, the link expired, or this address has already used its votes in the
 * category (votes_per_voter). The slot number plus a unique index make the limit
 * hold even when two links are confirmed at the same moment.
 */
class ConfirmVote
{
    public function __construct(
        private readonly VoterFingerprint $fingerprint,
        private readonly VoteTally $tally,
    ) {
        //
    }

    public function handle(string $token, string $ip): VoteConfirmation
    {
        $vote = PublicVote::findByToken($token);

        if ($vote === null) {
            return new VoteConfirmation(VoteOutcome::Invalid);
        }

        if ($vote->confirmed_at !== null) {
            return new VoteConfirmation(VoteOutcome::AlreadyConfirmed, $vote);
        }

        $round = $vote->round;

        if (! $round->isAcceptingVotes()) {
            return new VoteConfirmation(VoteOutcome::Closed, $vote);
        }

        if ($vote->token_expires_at === null || $vote->token_expires_at->isPast()) {
            return new VoteConfirmation(VoteOutcome::Expired, $vote);
        }

        $inPool = PublicVotingEntry::query()->where('round_id', $round->id)->where('entry_id', $vote->entry_id)
            ->whereHas('entry', fn ($q) => $q->where('status', EntryStatus::Submitted))->exists();

        if (! $inPool) {
            return new VoteConfirmation(VoteOutcome::Unavailable, $vote);
        }

        try {
            $outcome = DB::transaction(function () use ($vote, $round, $ip) {
                $locked = PublicVote::query()->lockForUpdate()->findOrFail($vote->id);

                if ($locked->confirmed_at !== null) {
                    return VoteOutcome::AlreadyConfirmed;
                }

                $used = PublicVote::query()->where('round_id', $round->id)->where('category_id', $locked->category_id)
                    ->where('email_hash', $locked->email_hash)->whereNotNull('confirmed_at')
                    ->lockForUpdate()->pluck('slot')->map(fn ($slot) => (int) $slot)->all();
                $free = collect(range(1, max(1, $round->votes_per_voter)))->first(fn (int $slot) => ! in_array($slot, $used, true));

                if ($free === null) {
                    return VoteOutcome::CategoryFull;
                }

                $locked->forceFill([
                    'confirmed_at' => now(),
                    'slot' => $free,
                    'confirm_ip_hash' => $this->fingerprint->ip($round, $ip),
                ])->save();

                return VoteOutcome::Confirmed;
            });
        } catch (UniqueConstraintViolationException) {
            $outcome = VoteOutcome::CategoryFull; // a parallel confirmation took the last slot
        }

        if ($outcome === VoteOutcome::Confirmed) {
            $this->tally->recount($round, [$vote->entry_id]);
            ScanVotes::dispatch($round);
        }

        return new VoteConfirmation($outcome, $vote->fresh());
    }
}
