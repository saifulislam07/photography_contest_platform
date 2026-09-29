<?php

use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\RoundStage;
use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\JudgingRound;
use App\Models\Prize;
use App\Models\RoundEntry;
use App\Models\User;

/*
 * A judged edition for the results tests (loaded with require_once):
 *
 * - Street: 4 submitted entries. Screening (finalized) advanced 0, 1, 2 into the
 *   final (finalized, ranks 1–3); entry 3 stopped at screening.
 * - Prizes: Street — First Prize (USD 1,500) and Street — Honorable Mention (no cash).
 */

/**
 * @return array{edition: Edition, category: Category, entries: list<Entry>, first: Prize, mention: Prize, screening: JudgingRound, final: JudgingRound}
 */
function judgedEdition(): array
{
    $edition = Edition::factory()->create(['year' => 2028, 'name' => 'Photo Awards 2028', 'timezone' => 'Asia/Dhaka']);
    $edition->phaseWindows()->create(['phase' => EditionPhase::Judging, 'starts_at' => now()->subWeek()]);
    $edition->phaseWindows()->create(['phase' => EditionPhase::Results, 'starts_at' => now()->addMonth()]);
    $edition->forceFill(['current_phase' => EditionPhase::Judging])->save();

    $category = Category::factory()->for($edition)->create(['name' => 'Street']);

    $entries = [];
    foreach (['Monsoon Market', 'Rickshaw Rain', 'Night Ferry', 'Tea Stall'] as $i => $title) {
        $user = User::factory()->create(['name' => "Entrant {$i}", 'email' => "entrant{$i}@results.test"]);
        $entry = Entry::factory()->for($user)->for($category)->status(EntryStatus::Submitted)->create(['title' => $title]);
        $entry->forceFill(['submitted_at' => now()->subMonth()])->save();
        $entries[] = $entry;
    }

    $round = function (string $name, RoundStage $stage, int $sequence) use ($edition, $category): JudgingRound {
        $round = new JudgingRound(['name' => $name, 'category_id' => $category->id, 'stage' => $stage, 'method' => ScoringMethod::Score, 'judges_per_entry' => null]);
        $round->edition_id = $edition->id;
        $round->sequence = $sequence;
        $round->save();
        $round->forceFill(['status' => RoundStatus::Finalized, 'advanced_at' => now()->subDay()])->save();

        return $round;
    };

    $screening = $round('Street — screening', RoundStage::Screening, 1);
    $final = $round('Street — final', RoundStage::Final, 2);

    foreach ($entries as $i => $entry) {
        RoundEntry::query()->forceCreate(['round_id' => $screening->id, 'entry_id' => $entry->id, 'final_score' => 9 - $i, 'final_rank' => $i + 1, 'advanced_at' => $i < 3 ? now()->subDays(2) : null]);
    }
    foreach (array_slice($entries, 0, 3) as $i => $entry) {
        RoundEntry::query()->forceCreate(['round_id' => $final->id, 'entry_id' => $entry->id, 'advanced_from_round_id' => $screening->id, 'final_score' => 8.5 - $i, 'final_rank' => $i + 1]);
    }

    $first = Prize::factory()->for($edition)->create(['category_id' => $category->id, 'title' => ['en' => 'Street — First Prize'], 'rank' => 1, 'cash_amount' => 150_000, 'currency' => 'USD']);
    $mention = Prize::factory()->for($edition)->create(['category_id' => $category->id, 'title' => ['en' => 'Street — Honorable Mention'], 'rank' => 4, 'cash_amount' => null, 'currency' => null]);

    return compact('edition', 'category', 'entries', 'first', 'mention', 'screening', 'final');
}
