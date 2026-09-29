<?php

use App\Actions\Judging\GenerateAssignments;
use App\Actions\Moderation\ModerateEntry;
use App\Enums\AdvanceRule;
use App\Enums\ModerationAction;
use App\Enums\Role;
use App\Enums\RoundStatus;
use App\Models\Category;
use App\Models\Entry;
use App\Models\RoundAssignment;
use App\Models\RoundEntry;
use App\Models\Score;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/JudgingTestSupport.php';

beforeEach(function () {
    Mail::fake();
    $this->edition = judgingEdition();
    $this->category = Category::factory()->for($this->edition)->create();
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
    $this->entries = submittedEntries($this->category, 4);
    $this->judges = judgesFor($this->edition, 2);

    $this->round = makeRound($this->edition, $this->category, 2, ['advance_rule' => AdvanceRule::TopN, 'advance_value' => 2]);
    $this->final = makeRound($this->edition, $this->category, 2, ['name' => 'Final', 'sequence' => 2]);
    app(GenerateAssignments::class)->handle($this->round);
    $this->round->forceFill(['status' => RoundStatus::Open])->save();
});

/**
 * Both judges score each entry: entry i gets (base[i], base[i] - 1).
 *
 * @param  list<int>  $base
 */
function scoreAll(array $base, bool $skipLast = false): void
{
    foreach (test()->entries as $i => $entry) {
        foreach (test()->judges as $j => $judge) {
            if ($skipLast && $i === count(test()->entries) - 1 && $j === 1) {
                continue;
            }
            Score::query()->create(['round_id' => test()->round->id, 'judge_id' => $judge->id, 'entry_id' => $entry->id, 'value' => $base[$i] - $j]);
        }
    }
}

it('shows the ranking with the cut line and exports it as CSV', function () {
    scoreAll([6, 9, 4, 8]);

    $this->actingAs($this->manager)->get(route('admin.editions.rounds.results', [$this->edition, $this->round]))
        ->assertOk()
        ->assertSeeInOrder([$this->entries[1]->code, $this->entries[3]->code, $this->entries[0]->code, $this->entries[2]->code])
        ->assertSee('Cut line at place 2')
        ->assertSee('Request verification');

    $csv = $this->get(route('admin.editions.rounds.results.csv', [$this->edition, $this->round]))->assertOk()->streamedContent();
    $lines = array_map('str_getcsv', explode("\n", trim(substr($csv, 3))));

    expect(substr($csv, 0, 3))->toBe("\u{FEFF}")
        ->and($lines[0][0])->toBe('Rank')
        ->and($lines[1][2])->toBe($this->entries[1]->code)
        ->and($lines[1][8])->toBe('8.5')
        ->and(end($lines[1]))->toBe('yes')
        ->and(end($lines[3]))->toBe('no');
});

it('needs a reason to advance while scores are missing, then fills the next round', function () {
    scoreAll([6, 9, 4, 8], skipLast: true);
    $advance = route('admin.editions.rounds.results.advance', [$this->edition, $this->round]);

    $this->actingAs($this->manager)->post($advance)->assertSessionHasErrors('override_reason');
    expect($this->round->fresh()->status)->toBe(RoundStatus::Open);

    $this->post($advance, ['override_reason' => 'Judge 2 is ill; the chair agreed.'])->assertSessionHas('status');

    $round = $this->round->fresh();
    $top = RoundEntry::query()->where('round_id', $round->id)->orderBy('final_rank')->get();

    expect($round->status)->toBe(RoundStatus::Finalized)
        ->and($round->advanced_at)->not->toBeNull()
        ->and($top->pluck('entry_id')->take(2)->all())->toBe([$this->entries[1]->id, $this->entries[3]->id])
        ->and((float) $top->first()->final_score)->toBe(8.5)
        ->and($top->whereNotNull('advanced_at')->count())->toBe(2)
        ->and($this->final->roundEntries()->pluck('entry_id')->sort()->values()->all())
        ->toBe(collect([$this->entries[1]->id, $this->entries[3]->id])->sort()->values()->all());

    $this->assertDatabaseHas('activity_log', ['event' => 'round_advanced', 'subject_id' => $round->id]);

    // Finalized: no second advance, no more overrides.
    $this->post($advance)->assertSessionHasErrors('round');
    $this->post(route('admin.editions.rounds.results.decide', [$this->edition, $this->round, $this->entries[0]->id]), ['decision' => 'include', 'reason' => 'x'])->assertStatus(409);
});

it('lets staff include or exclude entries by hand, with a reason', function () {
    scoreAll([6, 9, 4, 8]);
    $decide = fn (Entry $entry, array $data) => $this->post(route('admin.editions.rounds.results.decide', [$this->edition, $this->round, $entry->id]), $data);

    $this->actingAs($this->manager);
    $decide($this->entries[2], ['decision' => 'include'])->assertSessionHasErrors('reason');
    $decide($this->entries[2], ['decision' => 'include', 'reason' => 'Jury wants to see it again'])->assertSessionHas('status');
    $decide($this->entries[3], ['decision' => 'exclude', 'reason' => 'Rules issue under review'])->assertSessionHas('status');

    $this->post(route('admin.editions.rounds.results.advance', [$this->edition, $this->round]));

    expect(RoundEntry::query()->where('round_id', $this->round->id)->whereNotNull('advanced_at')->pluck('entry_id')->sort()->values()->all())
        ->toBe(collect([$this->entries[1]->id, $this->entries[2]->id])->sort()->values()->all());
});

it('drops a disqualified entry from rounds that are still running', function () {
    $entry = $this->entries[0];

    app(ModerateEntry::class)->handle($entry, ModerationAction::Disqualify, $this->manager, 'Composite image');

    expect(RoundEntry::query()->where('entry_id', $entry->id)->exists())->toBeFalse()
        ->and(RoundAssignment::query()->where('entry_id', $entry->id)->exists())->toBeFalse()
        ->and(RoundEntry::query()->where('round_id', $this->round->id)->count())->toBe(3);
});

it('keeps results away from staff without judging access', function () {
    $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();

    $this->actingAs($support)->get(route('admin.editions.rounds.results', [$this->edition, $this->round]))->assertForbidden();
    $this->post(route('admin.editions.rounds.results.advance', [$this->edition, $this->round]))->assertForbidden();
});
