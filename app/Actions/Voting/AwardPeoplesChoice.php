<?php

namespace App\Actions\Voting;

use App\Actions\Results\ComputeResults;
use App\Enums\ResultStage;
use App\Jobs\BuildShowcase;
use App\Mail\TemplateMail;
use App\Models\Award;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\PrizePayout;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Voting\VoteTally;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Gives the round's People's Choice prize to the entry the public chose: the one with
 * the most confirmed, not voided votes (in the prize's category, or overall). Reuses
 * Award, so results, certificates, payouts and the gallery treat it like any prize.
 *
 * Unlike jury prizes it may be given after the results are published (the vote often
 * runs afterwards); the winner is then emailed and a payout opened for a cash prize.
 */
class AwardPeoplesChoice
{
    public function __construct(
        private readonly VoteTally $tally,
        private readonly ComputeResults $compute,
    ) {
        //
    }

    /**
     * @param  array<string, string|null>  $citation  locale => text (empty: "Chosen by the public…")
     *
     * @throws ValidationException
     */
    public function handle(PublicVotingRound $round, Entry $entry, User $actor, array $citation = []): Award
    {
        $prize = $round->prize ?? throw ValidationException::withMessages(['entry_id' => __('Choose the prize this vote decides first (edit the vote).')]);
        $edition = Edition::query()->findOrFail($round->edition_id); // fresh settings

        if (! $round->hasEnded()) {
            throw ValidationException::withMessages(['entry_id' => __('Close the vote before giving the prize.')]);
        }

        if (! in_array($entry->id, $this->tally->leaders($round, $prize->category_id), true)) {
            throw ValidationException::withMessages(['entry_id' => __('The prize goes to the entry with the most votes (or one tied for first). Void fraudulent votes first if the ranking is wrong.')]);
        }

        $award = Award::query()->firstOrNew(['prize_id' => $prize->id]);

        if ($edition->resultsArePublished() && $award->exists && $award->entry_id !== $entry->id) {
            throw ValidationException::withMessages(['entry_id' => __('Results are published and this prize is already announced.')]);
        }

        $holdsOther = Award::query()->where('entry_id', $entry->id)->where('prize_id', '!=', $prize->id)->exists();

        if ($holdsOther && ! $edition->settings->allowMultipleAwards) {
            throw ValidationException::withMessages(['entry_id' => __('This entry already holds another award. Allow several awards per entry in the edition settings first.')]);
        }

        $votes = (int) PublicVotingEntry::query()->where('round_id', $round->id)->where('entry_id', $entry->id)->value('votes_count');
        $citation = array_filter(array_map(fn ($text) => filled($text) ? trim((string) $text) : null, $citation));
        $citation = $citation !== [] ? $citation : [
            (string) array_key_first(config('contest.locales')) => __('Chosen by the public with :count confirmed votes.', ['count' => number_format($votes)]),
        ];
        $isNewHolder = ! $award->exists || $award->entry_id !== $entry->id;

        $award->fill([
            'edition_id' => $edition->id,
            'entry_id' => $entry->id,
            'level' => ResultStage::Winner,
            'sort_order' => $prize->sort_order,
        ])->setTranslations('citation', $citation)->save();

        activity('voting')->causedBy($actor)->performedOn($round)->event('peoples_choice_awarded')
            ->withProperties(['prize' => $prize->id, 'entry' => $entry->code, 'votes' => $votes])
            ->log("{$prize->title} awarded to {$entry->code} ({$votes} votes)");

        $this->compute->handle($edition);

        if ($edition->resultsArePublished() && $isNewHolder) {
            $this->announce($edition, $award, $entry);
        }

        return $award;
    }

    /**
     * After publishing: open the payout, rebuild the gallery images, congratulate the winner.
     */
    private function announce(Edition $edition, Award $award, Entry $entry): void
    {
        $payout = (int) $award->prize->cash_amount > 0 ? PrizePayout::query()->firstOrCreate(['award_id' => $award->id], [
            'user_id' => $entry->user_id,
            'amount' => (int) $award->prize->cash_amount,
            'currency' => $award->prize->currency ?: $edition->default_currency,
        ]) : null;

        BuildShowcase::dispatch($edition);

        if ($entry->user->anonymized_at === null) {
            Mail::to($entry->user)->queue(new TemplateMail('results.winner', [
                'name' => $entry->user->name,
                'edition_name' => $edition->name,
                'awards' => [$award->title().' — “'.($entry->title ?: __('Untitled')).'”'],
                'payout_url' => $payout ? route('account.payouts.show', $payout) : route('account.results'),
            ]));
        }
    }
}
