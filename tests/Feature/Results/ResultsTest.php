<?php

use App\Actions\Results\AssignAward;
use App\Actions\Results\ComputeResults;
use App\Actions\Results\OverrideResult;
use App\Actions\Results\PublishResults;
use App\Data\EditionSettings;
use App\Enums\EditionPhase;
use App\Enums\PayoutStatus;
use App\Enums\ResultStage;
use App\Enums\Role;
use App\Enums\VerificationStatus;
use App\Jobs\IssueCertificates;
use App\Jobs\SendResultEmails;
use App\Mail\TemplateMail;
use App\Models\Award;
use App\Models\Category;
use App\Models\Certificate;
use App\Models\EntryResult;
use App\Models\PrizePayout;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/ResultsTestSupport.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");

    ['edition' => $this->edition, 'category' => $this->category, 'entries' => $this->entries, 'first' => $this->first, 'mention' => $this->mention] = judgedEdition();
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
});

/** Awards both prizes with citations: entry 0 wins, entry 1 gets the mention. */
function awardBoth(): void
{
    $assign = app(AssignAward::class);
    $assign->handle(test()->first, test()->entries[0], ResultStage::Winner, ['en' => 'A decisive moment, perfectly seen.'], test()->manager);
    $assign->handle(test()->mention, test()->entries[1], ResultStage::HonorableMention, ['en' => 'Rain as a character.'], test()->manager);
}

function stageOf(int $i): ResultStage
{
    return EntryResult::query()->where('entry_id', test()->entries[$i]->id)->sole()->stage;
}

describe('computing', function () {
    it('derives stages from the rounds reached and the awards', function () {
        $counts = app(ComputeResults::class)->handle($this->edition);

        expect(stageOf(0))->toBe(ResultStage::Finalist)
            ->and(stageOf(2))->toBe(ResultStage::Finalist)
            ->and(stageOf(3))->toBe(ResultStage::NotSelected)
            ->and($counts['finalist'])->toBe(3);

        $result = EntryResult::query()->where('entry_id', $this->entries[1]->id)->sole();
        expect($result->rank)->toBe(2)->and($result->score)->toBe(7.5);

        awardBoth();

        expect(stageOf(0))->toBe(ResultStage::Winner)
            ->and(stageOf(1))->toBe(ResultStage::HonorableMention)
            ->and(EntryResult::query()->where('entry_id', $this->entries[1]->id)->value('rank'))->toBe(4);
    });

    it('keeps staff overrides (with a reason) when recomputing', function () {
        app(ComputeResults::class)->handle($this->edition);
        $result = EntryResult::query()->where('entry_id', $this->entries[3]->id)->sole();
        $override = app(OverrideResult::class);

        expect(fn () => $override->handle($result, ResultStage::Shortlisted, '', $this->manager))->toThrow(ValidationException::class);
        expect(fn () => $override->handle($result, ResultStage::Winner, 'x', $this->manager))->toThrow(ValidationException::class, 'Assign an award');

        $override->handle($result, ResultStage::Shortlisted, 'Jury asked to recognise it.', $this->manager);
        app(ComputeResults::class)->handle($this->edition);

        expect($result->fresh())->stage->toBe(ResultStage::Shortlisted)->computed_stage->toBe(ResultStage::NotSelected);

        $override->handle($result->fresh(), null, null, $this->manager);
        expect($result->fresh()->stage)->toBe(ResultStage::NotSelected);
    });

    it('drops the result of an entry that is no longer in the running', function () {
        app(ComputeResults::class)->handle($this->edition);
        $this->entries[2]->forceFill(['status' => 'disqualified'])->save();

        app(ComputeResults::class)->handle($this->edition);

        expect(EntryResult::query()->where('entry_id', $this->entries[2]->id)->exists())->toBeFalse();
    });
});

describe('awards', function () {
    beforeEach(fn () => app(ComputeResults::class)->handle($this->edition));

    it('only goes to finalists of the prize category', function () {
        $assign = app(AssignAward::class);

        expect(fn () => $assign->handle($this->first, $this->entries[3], ResultStage::Winner, [], $this->manager))->toThrow(ValidationException::class, 'Only finalists');

        $other = Category::factory()->for($this->edition)->create();
        $this->entries[2]->forceFill(['category_id' => $other->id])->save();
        expect(fn () => $assign->handle($this->first, $this->entries[2], ResultStage::Winner, [], $this->manager))->toThrow(ValidationException::class, 'another category');
    });

    it('allows several awards per entry only when the edition does', function () {
        $assign = app(AssignAward::class);
        $assign->handle($this->first, $this->entries[0], ResultStage::Winner, [], $this->manager);

        expect(fn () => $assign->handle($this->mention, $this->entries[0], ResultStage::HonorableMention, [], $this->manager))->toThrow(ValidationException::class, 'already holds');

        $this->edition->settings = new EditionSettings(allowMultipleAwards: true);
        $this->edition->save();
        $assign->handle($this->mention, $this->entries[0]->fresh(), ResultStage::HonorableMention, [], $this->manager);

        expect($this->entries[0]->awards()->count())->toBe(2);
    });

    it('is managed from the awards page', function () {
        $this->actingAs($this->manager)->get(route('admin.editions.results.awards', $this->edition))
            ->assertOk()->assertSee('Street — First Prize')->assertSee($this->entries[0]->code);

        $this->post(route('admin.editions.results.awards.store', $this->edition), [
            'prize_id' => $this->first->id, 'entry_id' => $this->entries[2]->id, 'level' => 'winner', 'citation' => ['en' => 'Quiet and exact.'],
        ])->assertSessionHas('status');

        expect(Award::query()->where('prize_id', $this->first->id)->sole()->entry_id)->toBe($this->entries[2]->id);

        $this->delete(route('admin.editions.results.awards.destroy', [$this->edition, Award::query()->sole()]))->assertSessionHas('status');
        expect(Award::query()->count())->toBe(0);
    });
});

describe('publishing', function () {
    it('is blocked until the checklist is complete', function () {
        $publish = app(PublishResults::class);

        // No awards yet.
        expect(fn () => $publish->handle($this->edition, $this->manager))->toThrow(ValidationException::class, 'Every prize is assigned');

        awardBoth();

        // An open verification request blocks too.
        $request = VerificationRequest::query()->create(['entry_id' => $this->entries[0]->id, 'requested_items' => ['raw_file'], 'due_at' => now()->addDay(), 'requested_by' => $this->manager->id]);
        expect(fn () => $publish->handle($this->edition, $this->manager))->toThrow(ValidationException::class, 'verification');

        $request->update(['status' => VerificationStatus::Verified]);

        // A missing citation blocks.
        Award::query()->where('prize_id', $this->mention->id)->sole()->setTranslations('citation', [])->save();
        $this->actingAs($this->manager)->post(route('admin.editions.results.publish', $this->edition))->assertSessionHasErrors('publish');

        expect($this->edition->fresh()->resultsArePublished())->toBeFalse();
        $this->get(route('admin.editions.results.index', $this->edition))->assertOk()->assertSee('Every award has a jury citation');
    });

    it('lifts the embargo: results phase, payouts, emails and certificates', function () {
        awardBoth();

        $this->actingAs($this->manager)->post(route('admin.editions.results.publish', $this->edition))->assertSessionHas('status');

        $edition = $this->edition->fresh();
        expect($edition->resultsArePublished())->toBeTrue()
            ->and($edition->current_phase)->toBe(EditionPhase::Results)
            ->and($edition->getAttribute('results_published_by'))->toBe($this->manager->id);

        // A payout for the cash prize only.
        $payout = PrizePayout::query()->sole();
        expect($payout->user_id)->toBe($this->entries[0]->user_id)
            ->and($payout->amount)->toBe(150_000)
            ->and($payout->status)->toBe(PayoutStatus::AwaitingDetails);

        // Every entrant gets their result; the two award holders a congratulation.
        foreach ($this->entries as $entry) {
            Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'results.published' && $mail->hasTo($entry->user->email));
        }
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'results.published' && $mail->hasTo('entrant0@results.test')
            && str_contains(implode(' ', $mail->data['entries']), 'Winner: Street — First Prize'));
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'results.winner' && $mail->hasTo('entrant0@results.test')
            && $mail->data['payout_url'] === route('account.payouts.show', $payout));
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'results.winner' && $mail->hasTo('entrant1@results.test'));
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'results.winner', 2);

        // Certificates: winner, honorable mention, finalist — none for "not selected" (participation is off).
        expect(Certificate::query()->pluck('type', 'entry_id')->map->value->all())->toEqual([
            $this->entries[0]->id => 'winner',
            $this->entries[1]->id => 'honorable_mention',
            $this->entries[2]->id => 'finalist',
        ]);
        Storage::disk('local')->assertExists(Certificate::query()->where('entry_id', $this->entries[0]->id)->value('pdf_path'));

        // Emails are sent once, even when the job runs again.
        $sent = count(Mail::queued(TemplateMail::class));
        (new SendResultEmails($edition))->handle();
        expect(count(Mail::queued(TemplateMail::class)))->toBe($sent);

        // Only once.
        $this->post(route('admin.editions.results.publish', $this->edition))->assertSessionHasErrors('publish');
        $this->assertDatabaseHas('activity_log', ['event' => 'results_published', 'subject_id' => $this->edition->id]);
    });

    it('publishes on schedule, or clears a schedule that is not ready', function () {
        $this->actingAs($this->manager)->put(route('admin.editions.results.schedule', $this->edition), ['publish_at' => now('Asia/Dhaka')->addHour()->format('Y-m-d\TH:i')])
            ->assertSessionHas('status');
        expect($this->edition->fresh()->results_publish_at)->not->toBeNull();

        $this->travel(2)->hours();
        $this->artisan('results:publish-scheduled')->assertSuccessful();

        // Not ready (no awards): nothing published, schedule cleared, logged.
        expect($this->edition->fresh())->results_published_at->toBeNull()->results_publish_at->toBeNull();
        $this->assertDatabaseHas('activity_log', ['event' => 'scheduled_publish_blocked']);

        awardBoth();
        $this->edition->forceFill(['results_publish_at' => now()->subMinute()])->save();
        $this->artisan('results:publish-scheduled')->assertSuccessful();

        expect($this->edition->fresh()->resultsArePublished())->toBeTrue()
            ->and($this->edition->fresh()->getAttribute('results_published_by'))->toBeNull();
    });
});

describe('embargo', function () {
    it('shows no result anywhere before publishing', function () {
        awardBoth();
        $winner = $this->entries[0]->user;
        $secrets = ['Winner', 'Finalist', 'Honorable', 'First Prize', 'decisive moment', 'winner', 'finalist'];

        // User panel pages carry no stage, award, citation or score.
        foreach ([route('account.results'), route('account.entries.index'), route('account.dashboard'), route('account.certificates')] as $url) {
            $response = $this->actingAs($winner)->get($url)->assertOk();
            $props = json_encode($response->viewData('page')['props']);

            foreach ($secrets as $secret) {
                expect($props)->not->toContain($secret);
            }
        }

        $this->get(route('account.results'))->assertInertia(fn (Assert $page) => $page
            ->where('editions.0.published', false)
            ->where('editions.0.entries.0.result', null)
            ->missing('editions.0.entries.0.awards'));

        // Follow-up jobs do nothing while embargoed.
        (new SendResultEmails($this->edition))->handle();
        (new IssueCertificates($this->edition))->handle();
        Mail::assertNotQueued(TemplateMail::class, fn (TemplateMail $mail) => str_starts_with($mail->key, 'results.'));
        expect(Certificate::query()->count())->toBe(0);

        // A certificate of an unpublished edition does not verify.
        $certificate = Certificate::query()->create(['entry_id' => $this->entries[0]->id, 'edition_id' => $this->edition->id, 'type' => 'winner', 'code' => 'EMBARGO234',
            'recipient_name' => 'x', 'disk' => 'local', 'issued_at' => now()]);
        $this->get(route('certificates.verify', $certificate->code))->assertNotFound();
        $this->get(route('account.certificates.download', $certificate))->assertNotFound();
    });

    it('opens the results page once published', function () {
        awardBoth();
        app(PublishResults::class)->handle($this->edition, $this->manager);

        $this->actingAs($this->entries[0]->user)->get(route('account.results'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('editions.0.published', true)
                ->where('editions.0.entries.0.result.stage', 'winner')
                ->where('editions.0.entries.0.result.score', null) // scores hidden by default
                ->where('editions.0.entries.0.awards.0.title', 'Street — First Prize')
                ->where('editions.0.entries.0.awards.0.citation', 'A decisive moment, perfectly seen.')
                ->where('editions.0.entries.0.awards.0.payout.status', 'awaiting_details')
                ->has('editions.0.entries.0.certificate.download'));

        $this->actingAs($this->entries[3]->user)->get(route('account.results'))
            ->assertInertia(fn (Assert $page) => $page->where('editions.0.entries.0.result.stage', 'not_selected')->where('editions.0.entries.0.certificate', null));
    });
});

describe('admin access', function () {
    it('renders the results pages for managers', function () {
        app(ComputeResults::class)->handle($this->edition);

        $this->actingAs($this->manager);
        $this->get(route('admin.editions.results.index', $this->edition))->assertOk()->assertSee('Publishing checklist')->assertSee('Embargoed');
        $this->get(route('admin.editions.results.entries', [$this->edition, 'stage' => 'finalist']))->assertOk()->assertSee($this->entries[0]->code)->assertDontSee($this->entries[3]->code);
        $this->post(route('admin.editions.results.compute', $this->edition))->assertSessionHas('status');

        $result = EntryResult::query()->where('entry_id', $this->entries[3]->id)->sole();
        $this->post(route('admin.editions.results.override', [$this->edition, $result]), ['stage' => 'longlisted', 'reason' => 'Strong series'])->assertSessionHas('status');
        expect($result->fresh()->stage)->toBe(ResultStage::Longlisted);
    });

    it('keeps results away from roles without access', function () {
        foreach ([Role::Support, Role::Finance] as $role) {
            $user = User::factory()->withRole($role)->withTwoFactor()->create();
            $this->actingAs($user)->get(route('admin.editions.results.index', $this->edition))->assertForbidden();
        }

        $this->actingAs(User::factory()->create())->get(route('admin.editions.results.index', $this->edition))->assertForbidden();
    });
});
