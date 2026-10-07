<?php

namespace App\Actions\Results;

use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Models\Award;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryResult;
use App\Models\Prize;
use App\Models\PublicVotingRound;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Gives a prize to a finalist (or changes who holds it) with the jury's
 * citation. Before publishing only; afterwards only the citation can change.
 */
class AssignAward
{
    public function __construct(private readonly ComputeResults $compute)
    {
        //
    }

    /**
     * @param  array<string, string|null>  $citation  locale => text
     *
     * @throws ValidationException
     */
    public function handle(Prize $prize, Entry $entry, ResultStage $level, array $citation, User $actor): Award
    {
        $edition = Edition::query()->findOrFail($prize->edition_id); // fresh settings
        $award = Award::query()->firstOrNew(['prize_id' => $prize->id]);
        $citation = array_filter(array_map(fn ($text) => filled($text) ? trim((string) $text) : null, $citation));

        if (PublicVotingRound::query()->where('prize_id', $prize->id)->exists()) {
            throw ValidationException::withMessages(['prize_id' => __('The public decides this prize: give it from the People\'s Choice ranking.')]);
        }

        if (! in_array($level, [ResultStage::Winner, ResultStage::HonorableMention], true)) {
            throw ValidationException::withMessages(['level' => __('An award is a win or an honorable mention.')]);
        }

        if ($edition->resultsArePublished()) {
            if (! $award->exists || $award->entry_id !== $entry->id || $award->level !== $level) {
                throw ValidationException::withMessages(['entry_id' => __('Results are published: only the citation can still change.')]);
            }

            $award->setTranslations('citation', $citation)->save();

            return $award;
        }

        if ($entry->edition_id !== $edition->id || $entry->status !== EntryStatus::Submitted) {
            throw ValidationException::withMessages(['entry_id' => __('This entry is not in the running.')]);
        }

        if ($prize->category_id !== null && $entry->category_id !== $prize->category_id) {
            throw ValidationException::withMessages(['entry_id' => __('This prize is for another category.')]);
        }

        $judged = EntryResult::query()->where('entry_id', $entry->id)->first();

        if ($judged === null) {
            $this->compute->handle($edition);
            $judged = EntryResult::query()->where('entry_id', $entry->id)->first();
        }
        $holdsAward = Award::query()->where('entry_id', $entry->id)->exists();

        if (! $holdsAward && ($judged === null || ! $judged->computed_stage->atLeast(ResultStage::Finalist))) {
            throw ValidationException::withMessages(['entry_id' => __('Only finalists can receive an award. Advance the entry through the final round first.')]);
        }

        $other = Award::query()->where('entry_id', $entry->id)->where('prize_id', '!=', $prize->id)->exists();

        if ($other && ! $edition->settings->allowMultipleAwards) {
            throw ValidationException::withMessages(['entry_id' => __('This entry already holds another award. Allow several awards per entry in the edition settings first.')]);
        }

        $award->fill([
            'edition_id' => $edition->id,
            'entry_id' => $entry->id,
            'level' => $level,
            'sort_order' => $prize->sort_order,
        ])->setTranslations('citation', $citation)->save();

        activity('results')->causedBy($actor)->performedOn($award)->event('award_assigned')
            ->withProperties(['prize' => $prize->id, 'entry' => $entry->code, 'level' => $level->value])
            ->log("{$prize->title} awarded to {$entry->code}");

        $this->compute->handle($edition);

        return $award;
    }
}
