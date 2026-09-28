<?php

use App\Actions\Judging\BuildRoundEntries;
use App\Actions\Judging\DeclareConflict;
use App\Actions\Judging\GenerateAssignments;
use App\Enums\EntryStatus;
use App\Enums\RoundStatus;
use App\Models\Category;
use App\Models\ConflictOfInterest;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\RoundEntry;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/JudgingTestSupport.php';

beforeEach(function () {
    $this->edition = judgingEdition();
    $this->category = Category::factory()->for($this->edition)->create();
});

it('puts only submitted entries into the first round', function () {
    $submitted = submittedEntries($this->category, 3);
    submittedEntries($this->category, 1, EntryStatus::Draft);
    submittedEntries($this->category, 1, EntryStatus::InCart);
    submittedEntries($this->category, 1, EntryStatus::Rejected);
    submittedEntries($this->category, 1, EntryStatus::Disqualified);
    submittedEntries($this->category, 1, EntryStatus::Withdrawn);
    submittedEntries(Category::factory()->for($this->edition)->create(), 2); // other category

    $round = makeRound($this->edition, $this->category, null);

    expect(app(BuildRoundEntries::class)->handle($round))->toBe(3)
        ->and($round->roundEntries()->pluck('entry_id')->sort()->values()->all())->toBe(collect($submitted)->pluck('id')->sort()->values()->all());

    // An "all categories" round takes every submitted entry of the edition.
    $all = makeRound($this->edition, null, null);
    expect(app(BuildRoundEntries::class)->handle($all))->toBe(5);
});

it('takes only advanced entries into a later round', function () {
    $entries = submittedEntries($this->category, 4);
    $first = makeRound($this->edition, $this->category, null);
    app(BuildRoundEntries::class)->handle($first);
    RoundEntry::query()->where('round_id', $first->id)->whereIn('entry_id', [$entries[0]->id, $entries[2]->id])->update(['advanced_at' => now()]);

    $second = makeRound($this->edition, $this->category, null, ['name' => 'Shortlist', 'sequence' => 2]);
    app(BuildRoundEntries::class)->handle($second);

    expect($second->roundEntries()->pluck('entry_id')->sort()->values()->all())->toBe([$entries[0]->id, $entries[2]->id])
        ->and($second->roundEntries()->value('advanced_from_round_id'))->toBe($first->id);

    // An advanced entry disqualified afterwards drops out on rebuild.
    $entries[2]->forceFill(['status' => EntryStatus::Disqualified])->save();
    app(BuildRoundEntries::class)->handle($second);
    expect($second->roundEntries()->pluck('entry_id')->all())->toBe([$entries[0]->id]);
});

it('gives every entry exactly K judges with loads differing by at most one', function (int $entries, int $judges, int $k) {
    submittedEntries($this->category, $entries);
    judgesFor($this->edition, $judges);
    $round = makeRound($this->edition, $this->category, $k);

    $summary = app(GenerateAssignments::class)->handle($round);
    $map = assignmentMap($round);

    expect($summary->entries)->toBe($entries)
        ->and($summary->assignments)->toBe($entries * $k)
        ->and($summary->shortfalls)->toBe([])
        ->and(count($map))->toBe($entries)
        ->and(collect($map)->every(fn ($ids) => count($ids) === $k && count(array_unique($ids)) === $k))->toBeTrue()
        ->and($summary->isBalanced())->toBeTrue()
        ->and(array_sum($summary->loads))->toBe($entries * $k);
})->with([
    '12 entries, 5 judges, K=3' => [12, 5, 3],
    '37 entries, 7 judges, K=2' => [37, 7, 2],
    '10 entries, 4 judges, K=4' => [10, 4, 4],
    '1 entry, 3 judges, K=1' => [1, 3, 1],
]);

it('is deterministic for a round and repeatable while it is a draft', function () {
    submittedEntries($this->category, 20);
    judgesFor($this->edition, 6);
    $round = makeRound($this->edition, $this->category, 3);

    app(GenerateAssignments::class)->handle($round);
    $first = assignmentMap($round);
    app(GenerateAssignments::class)->handle($round->fresh());

    expect(assignmentMap($round))->toBe($first)
        ->and($round->assignments()->count())->toBe(60);
});

it('assigns every entry to every judge without K', function () {
    submittedEntries($this->category, 6);
    judgesFor($this->edition, 3);
    $round = makeRound($this->edition, $this->category, null);

    expect(app(GenerateAssignments::class)->handle($round)->assignments)->toBe(18);
});

it('never assigns conflicted entries, own entries included', function () {
    $entries = submittedEntries($this->category, 10);
    $judges = judgesFor($this->edition, 4);

    // Judge 0 knows the maker of entry 0; judge 1 recognises entry 1; judge 2 entered entry 2 themselves.
    ConflictOfInterest::query()->create(['judge_id' => $judges[0]->id, 'edition_id' => $this->edition->id, 'user_id' => $entries[0]->user_id, 'reason' => 'Friend', 'declared_by' => 'admin']);
    ConflictOfInterest::query()->create(['judge_id' => $judges[1]->id, 'edition_id' => $this->edition->id, 'entry_id' => $entries[1]->id, 'reason' => 'Seen before', 'declared_by' => 'judge']);
    $entries[2]->forceFill(['user_id' => $judges[2]->user_id])->save();

    foreach ([null, 2] as $k) {
        $round = makeRound($this->edition, $this->category, $k, ['name' => 'K '.($k ?? 'all')]);
        app(GenerateAssignments::class)->handle($round);
        $map = assignmentMap($round);

        expect($map[$entries[0]->id])->not->toContain($judges[0]->id)
            ->and($map[$entries[1]->id])->not->toContain($judges[1]->id)
            ->and($map[$entries[2]->id])->not->toContain($judges[2]->id);

        if ($k !== null) {
            expect(collect($map)->every(fn ($ids) => count($ids) === 2))->toBeTrue();
        }
    }
});

it('reports entries that cannot get K eligible judges', function () {
    $entries = submittedEntries($this->category, 3);
    $judges = judgesFor($this->edition, 2);
    ConflictOfInterest::query()->create(['judge_id' => $judges[0]->id, 'edition_id' => $this->edition->id, 'entry_id' => $entries[0]->id, 'reason' => 'x', 'declared_by' => 'admin']);

    $summary = app(GenerateAssignments::class)->handle(makeRound($this->edition, $this->category, 2));

    expect($summary->shortfalls)->toBe([$entries[0]->code])
        ->and($summary->assignments)->toBe(5);
});

it('refuses impossible or late generation', function () {
    submittedEntries($this->category, 2);
    judgesFor($this->edition, 2);

    expect(fn () => app(GenerateAssignments::class)->handle(makeRound($this->edition, $this->category, 3)))
        ->toThrow(ValidationException::class, '3 judges per entry');

    $open = makeRound($this->edition, $this->category, 1, ['name' => 'Open one']);
    $open->forceFill(['status' => RoundStatus::Open])->save();
    expect(fn () => app(GenerateAssignments::class)->handle($open))->toThrow(ValidationException::class);

    $empty = Edition::factory()->create();
    expect(fn () => app(GenerateAssignments::class)->handle(makeRound($empty, null, null)))->toThrow(ValidationException::class, 'judges');
});

it('reassigns after a conflict is declared in a K round', function () {
    submittedEntries($this->category, 8);
    $judges = judgesFor($this->edition, 4);
    $round = makeRound($this->edition, $this->category, 2);
    app(GenerateAssignments::class)->handle($round);

    $target = Entry::query()->findOrFail($round->assignments()->where('judge_id', $judges[0]->id)->value('entry_id'));

    $result = app(DeclareConflict::class)->handle($judges[0], null, $target, 'Recognised the scene', 'judge', $judges[0]->user);

    $map = assignmentMap($round);
    expect($result['removed'])->toBe(1)
        ->and($result['reassigned'])->toBe(1)
        ->and($map[$target->id])->not->toContain($judges[0]->id)
        ->and($map[$target->id])->toHaveCount(2)
        ->and(collect($map)->every(fn ($ids) => count($ids) === 2))->toBeTrue();
});

it('only removes the judge in all-judges rounds and leaves closed rounds alone', function () {
    $entries = submittedEntries($this->category, 3);
    $judges = judgesFor($this->edition, 3);

    $open = makeRound($this->edition, $this->category, null, ['name' => 'Open']);
    app(GenerateAssignments::class)->handle($open);
    $open->forceFill(['status' => RoundStatus::Open])->save();

    $closed = makeRound($this->edition, $this->category, null, ['name' => 'Closed']);
    app(GenerateAssignments::class)->handle($closed);
    $closed->forceFill(['status' => RoundStatus::Closed])->save();

    // A whole entrant: every entry of theirs.
    $result = app(DeclareConflict::class)->handle($judges[1], $entries[0]->user, null, 'Cousin', 'admin', null);

    expect($result)->toMatchArray(['removed' => 1, 'reassigned' => 0])
        ->and(assignmentMap($open)[$entries[0]->id])->not->toContain($judges[1]->id)
        ->and(assignmentMap($closed)[$entries[0]->id])->toContain($judges[1]->id);
});
