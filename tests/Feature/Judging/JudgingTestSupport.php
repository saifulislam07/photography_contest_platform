<?php

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Enums\RoundStage;
use App\Enums\ScoringMethod;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\User;

/*
 * Helpers for the judging tests (loaded with require_once).
 */

function judgingEdition(): Edition
{
    return Edition::factory()->create(['year' => 2027, 'name' => 'Photo Contest 2027']);
}

/**
 * @return list<Entry>
 */
function submittedEntries(Category $category, int $count, EntryStatus $status = EntryStatus::Submitted): array
{
    $entries = [];

    for ($i = 0; $i < $count; $i++) {
        $entry = Entry::factory()->for(User::factory())->for($category)->status($status)->create();
        $entry->forceFill(['submitted_at' => $status === EntryStatus::Draft ? null : now()])->save();
        $entries[] = $entry;
    }

    return $entries;
}

/**
 * @return list<Judge>
 */
function judgesFor(Edition $edition, int $count): array
{
    $judges = [];

    for ($i = 0; $i < $count; $i++) {
        $user = User::factory()->withRole(Role::Judge)->withTwoFactor()->create();
        $judges[] = Judge::query()->create(['user_id' => $user->id, 'edition_id' => $edition->id, 'is_active' => true]);
    }

    return $judges;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function makeRound(Edition $edition, ?Category $category, ?int $perEntry, array $attributes = []): JudgingRound
{
    $round = new JudgingRound([
        'name' => 'Screening',
        'category_id' => $category?->id,
        'stage' => RoundStage::Screening,
        'method' => ScoringMethod::Score,
        'judges_per_entry' => $perEntry,
        ...$attributes,
    ]);
    $round->edition_id = $edition->id;
    $round->sequence = $attributes['sequence'] ?? 1;
    $round->save();

    return $round;
}

/**
 * entry id => sorted judge ids
 *
 * @return array<int, list<int>>
 */
function assignmentMap(JudgingRound $round): array
{
    return $round->assignments()->orderBy('entry_id')->orderBy('judge_id')->get()
        ->groupBy('entry_id')
        ->map(fn ($rows) => $rows->pluck('judge_id')->all())
        ->all();
}
