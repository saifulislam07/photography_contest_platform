<?php

use App\Actions\Judging\GenerateAssignments;
use App\Actions\Judging\TransitionRound;
use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Enums\RoundStatus;
use App\Mail\TemplateMail;
use App\Models\Category;
use App\Models\ConflictOfInterest;
use App\Models\Edition;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/JudgingTestSupport.php';

beforeEach(function () {
    Mail::fake();
    $this->edition = judgingEdition();
    $this->category = Category::factory()->for($this->edition)->create();
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
});

it('moves rounds only along draft → open → closed → finalized', function () {
    submittedEntries($this->category, 4);
    judgesFor($this->edition, 2);
    $round = makeRound($this->edition, $this->category, 1);
    $transition = app(TransitionRound::class);

    // Cannot open without assignments, nor skip a state.
    expect(fn () => $transition->handle($round, RoundStatus::Open, null))->toThrow(ValidationException::class, 'Generate the assignments');
    expect(fn () => $transition->handle($round, RoundStatus::Closed, null))->toThrow(ValidationException::class);

    app(GenerateAssignments::class)->handle($round);
    $transition->handle($round, RoundStatus::Open, null);
    expect($round->status)->toBe(RoundStatus::Open)->and($round->opens_at)->not->toBeNull();

    // Assignments are fixed once open.
    expect(fn () => app(GenerateAssignments::class)->handle($round))->toThrow(ValidationException::class);

    $transition->handle($round, RoundStatus::Closed, null);
    $transition->handle($round, RoundStatus::Open, null); // reopen
    $transition->handle($round, RoundStatus::Closed, null);
    $transition->handle($round, RoundStatus::Finalized, null);

    expect(fn () => $transition->handle($round, RoundStatus::Open, null))->toThrow(ValidationException::class);
    expect($round->fresh()->status)->toBe(RoundStatus::Finalized);
});

it('emails each assigned judge once when the round first opens', function () {
    submittedEntries($this->category, 6);
    $judges = judgesFor($this->edition, 3);
    $idle = judgesFor($this->edition, 1)[0];
    $idle->update(['is_active' => false]);
    $round = makeRound($this->edition, $this->category, 2, ['closes_at' => now()->addWeek()]);
    app(GenerateAssignments::class)->handle($round);

    app(TransitionRound::class)->handle($round, RoundStatus::Open, $this->manager);

    Mail::assertQueued(TemplateMail::class, 3);
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'judging.round_opened'
        && $mail->hasTo($judges[0]->user->email) && $mail->data['entry_count'] === 4);
    Mail::assertNotQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo($idle->user->email));

    // Reopening later does not email again.
    app(TransitionRound::class)->handle($round, RoundStatus::Closed, null);
    app(TransitionRound::class)->handle($round, RoundStatus::Open, null);
    Mail::assertQueued(TemplateMail::class, 3);
});

it('invites a new judge with a password link and the judge role', function () {
    $this->actingAs($this->manager)->post(route('admin.editions.judges.store', $this->edition), [
        'name' => 'Tanvir Hasan', 'email' => 'Tanvir@Example.com', 'is_chair' => '1',
    ])->assertRedirect()->assertSessionHas('status');

    $user = User::query()->where('email', 'tanvir@example.com')->sole();
    $judge = Judge::query()->sole();

    expect($user->isJudge())->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($judge->is_chair)->toBeTrue()
        ->and($judge->edition_id)->toBe($this->edition->id);

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'judge.invitation'
        && $mail->hasTo('tanvir@example.com')
        && str_contains($mail->data['action_url'], '/reset-password/')
        && $mail->data['action_label'] === 'Choose your password');

    // An existing account keeps its password and gets a sign-in link.
    $existing = User::factory()->create(['email' => 'rina@example.com']);
    $this->actingAs($this->manager)->post(route('admin.editions.judges.store', $this->edition), ['name' => 'x', 'email' => 'rina@example.com']);
    expect($existing->fresh()->isJudge())->toBeTrue();
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo('rina@example.com') && $mail->data['action_url'] === route('login'));
});

it('refuses judges who have entered the edition', function () {
    $entry = submittedEntries($this->category, 1)[0];

    $this->actingAs($this->manager)->post(route('admin.editions.judges.store', $this->edition), ['name' => 'x', 'email' => $entry->user->email])
        ->assertSessionHasErrors('email');

    expect(Judge::query()->count())->toBe(0);
});

it('lets managers run the judging pages and keeps other roles out', function () {
    submittedEntries($this->category, 3);
    judgesFor($this->edition, 2);

    $this->actingAs($this->manager)->post(route('admin.editions.rounds.store', $this->edition), [
        'name' => 'Screening', 'category_id' => $this->category->id, 'stage' => 'screening', 'method' => 'score',
        'scale_min' => 1, 'scale_max' => 10, 'judges_per_entry' => 1, 'advance_rule' => 'top_n', 'advance_value' => 2,
        'show_titles' => '1', 'closes_at' => '2027-04-20T23:59',
    ])->assertRedirect();

    $round = JudgingRound::query()->sole();
    expect($round->sequence)->toBe(1)
        ->and($round->closes_at?->utc()->format('Y-m-d H:i'))->toBe('2027-04-20 17:59'); // Asia/Dhaka → UTC

    $this->actingAs($this->manager)->post(route('admin.editions.rounds.generate', [$this->edition, $round]))->assertSessionHas('status', '3 assignments for 3 entries.');
    $this->actingAs($this->manager)->get(route('admin.editions.rounds.show', [$this->edition, $round]))->assertOk()->assertSee('Load per judge');
    $this->actingAs($this->manager)->get(route('admin.editions.rounds.index', $this->edition))->assertOk()->assertSee('Screening');
    $this->actingAs($this->manager)->get(route('admin.editions.judges.index', $this->edition))->assertOk();
    $this->actingAs($this->manager)->post(route('admin.editions.rounds.transition', [$this->edition, $round]), ['status' => 'open'])->assertSessionHas('status');

    // Rounds of another edition are not reachable through this one.
    $other = makeRound(Edition::factory()->create(), null, null);
    $this->actingAs($this->manager)->get(route('admin.editions.rounds.show', [$this->edition, $other]))->assertNotFound();

    foreach ([Role::Support, Role::Finance] as $role) {
        $this->actingAs(User::factory()->withRole($role)->withTwoFactor()->create())
            ->get(route('admin.editions.rounds.index', $this->edition))->assertForbidden();
    }
});

it('records admin conflicts from the conflicts page', function () {
    $entry = submittedEntries($this->category, 1)[0];
    $judge = judgesFor($this->edition, 1)[0];

    $this->actingAs($this->manager)->post(route('admin.editions.conflicts.store', $this->edition), [
        'judge_id' => $judge->id, 'entry_code' => strtolower($entry->code), 'reason' => 'Former student',
    ])->assertSessionHas('status');

    $conflict = ConflictOfInterest::query()->sole();
    expect($conflict->entry_id)->toBe($entry->id)->and($conflict->declared_by)->toBe('admin')->and($conflict->declared_by_user_id)->toBe($this->manager->id);

    $this->actingAs($this->manager)->post(route('admin.editions.conflicts.store', $this->edition), ['judge_id' => $judge->id, 'entry_code' => 'E27-NOPE00', 'reason' => 'x'])
        ->assertSessionHasErrors('entry_code');
    $this->actingAs($this->manager)->get(route('admin.editions.conflicts.index', $this->edition))->assertOk()->assertSee('Former student');
});

it('keeps drafts out of judging even when a judge is also a photographer', function () {
    submittedEntries($this->category, 2, EntryStatus::Draft);
    judgesFor($this->edition, 1);

    expect(app(GenerateAssignments::class)->handle(makeRound($this->edition, $this->category, null))->entries)->toBe(0);
});
