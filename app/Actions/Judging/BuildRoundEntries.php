<?php

namespace App\Actions\Judging;

use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\JudgingRound;
use App\Models\RoundEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fills a draft round with its entries:
 *
 * - the first round of a scope takes the submitted entries (rejected,
 *   disqualified and withdrawn ones are not "submitted");
 * - a later round takes the entries advanced from the round before it.
 *
 * Safe to run again while the round is a draft: entries that no longer
 * qualify are removed, new ones added.
 */
class BuildRoundEntries
{
    /**
     * @return int number of entries in the round
     *
     * @throws ValidationException
     */
    public function handle(JudgingRound $round): int
    {
        if (! $round->isEditable()) {
            throw ValidationException::withMessages(['round' => __('Entries can only change while the round is a draft.')]);
        }

        $previous = $round->previousRound();

        $entryIds = $previous === null
            ? Entry::query()
                ->where('edition_id', $round->edition_id)
                ->when($round->category_id, fn ($q, $id) => $q->where('category_id', $id))
                ->where('status', EntryStatus::Submitted)
                ->pluck('id')
            : RoundEntry::query()
                ->where('round_id', $previous->id)
                ->whereNotNull('advanced_at')
                // Moderation after the previous round can still remove an entry.
                ->whereHas('entry', fn ($q) => $q->where('status', EntryStatus::Submitted))
                ->pluck('entry_id');

        DB::transaction(function () use ($round, $entryIds, $previous) {
            $round->roundEntries()->whereNotIn('entry_id', $entryIds)->delete();
            $round->assignments()->whereNotIn('entry_id', $entryIds)->delete();

            $existing = $round->roundEntries()->pluck('entry_id')->all();
            $now = now();

            $rows = $entryIds->diff($existing)->map(fn ($id) => [
                'round_id' => $round->id,
                'entry_id' => $id,
                'advanced_from_round_id' => $previous?->id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->values()->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                RoundEntry::query()->insert($chunk);
            }
        });

        return $entryIds->count();
    }
}
