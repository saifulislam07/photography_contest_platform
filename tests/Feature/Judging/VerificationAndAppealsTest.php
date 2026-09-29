<?php

use App\Actions\Moderation\ModerateEntry;
use App\Enums\EntryStatus;
use App\Enums\ModerationAction;
use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Enums\VerificationStatus;
use App\Mail\TemplateMail;
use App\Models\Appeal;
use App\Models\Category;
use App\Models\Upload;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/JudgingTestSupport.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}?sig=x");
    $this->app->instance(MultipartStorage::class, new FakeMultipartStorage);

    $this->edition = judgingEdition();
    $this->category = Category::factory()->for($this->edition)->create();
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
    $this->entries = submittedEntries($this->category, 3);
    $this->entry = $this->entries[0];
    $this->owner = $this->entry->user;
});

function askForProof(array $overrides = []): VerificationRequest
{
    test()->actingAs(test()->manager)->post(route('admin.verification.store'), [
        'entry_ids' => [test()->entry->id],
        'items' => ['raw_file', 'original_file'],
        'message' => 'Please send the NEF.',
        'due_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ...$overrides,
    ])->assertSessionHas('status');

    return VerificationRequest::query()->where('entry_id', test()->entry->id)->latest('id')->firstOrFail();
}

function verificationFile(VerificationRequest $request, array $attributes = []): Upload
{
    return Upload::factory()->for($request->entry->user)->status(UploadStatus::Ready)->create([
        'edition_id' => $request->entry->edition_id,
        'category_id' => $request->entry->category_id,
        'purpose' => Upload::PURPOSE_VERIFICATION,
        'verification_request_id' => $request->id,
        'original_name' => 'DSC_0001.NEF',
        ...$attributes,
    ]);
}

describe('verification', function () {
    it('asks shortlisted entrants by email, once per entry', function () {
        $request = askForProof();

        expect($request->status)->toBe(VerificationStatus::Requested)
            ->and($request->requested_items)->toBe(['raw_file', 'original_file'])
            ->and($request->requested_by)->toBe($this->manager->id);

        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'verification.requested'
            && $mail->hasTo($this->owner->email)
            && $mail->data['upload_url'] === route('account.verification.show', $request)
            && $mail->data['items'] === ['RAW file', 'Original, unedited file']);

        // Asked again together with another entry: the first is skipped.
        $this->post(route('admin.verification.store'), [
            'entry_ids' => [$this->entry->id, $this->entries[1]->id], 'items' => ['raw_file'], 'due_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
        ])->assertSessionHas('status', fn (string $status) => str_contains($status, '1 verification request sent') && str_contains($status, $this->entry->code));

        expect(VerificationRequest::query()->count())->toBe(2);
    });

    it('validates the request', function () {
        $this->actingAs($this->manager)->post(route('admin.verification.store'), ['entry_ids' => [$this->entry->id], 'items' => ['selfie'], 'due_at' => now()->addDay()->toDateTimeString()])
            ->assertSessionHasErrors('items.0');
        $this->post(route('admin.verification.store'), ['entry_ids' => [$this->entry->id], 'items' => ['raw_file'], 'due_at' => now()->subDay()->toDateTimeString()])
            ->assertSessionHasErrors('due_at');

        $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();
        $this->actingAs($support)->post(route('admin.verification.store'), ['entry_ids' => [$this->entry->id], 'items' => ['raw_file'], 'due_at' => now()->addDay()->toDateTimeString()])
            ->assertForbidden();
        $this->get(route('admin.verification.index'))->assertOk();
    });

    it('lets only the owner upload RAW files while the request is open', function () {
        $request = askForProof();
        $start = fn (array $data = []) => $this->postJson(route('uploads.verification.store'), [
            'verification_request_id' => $request->id, 'filename' => 'DSC_0001.NEF', 'type' => '', 'size' => 60_000_000, ...$data,
        ]);

        $this->actingAs($this->owner);
        $start()->assertCreated();
        $upload = Upload::query()->where('verification_request_id', $request->id)->sole();

        expect($upload->purpose)->toBe(Upload::PURPOSE_VERIFICATION)
            ->and($upload->path)->toStartWith("verification/2027/{$this->owner->id}/")
            ->and($upload->path)->toEndWith('.nef');

        $start(['filename' => 'virus.exe'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $start(['size' => 900 * 1024 * 1024])->assertUnprocessable()->assertJsonValidationErrors('file');

        // The verification endpoints (open after entries close) only serve verification uploads.
        $this->postJson(route('uploads.verification.parts.sign', $upload), ['partNumber' => 1])->assertOk();
        $entryUpload = Upload::factory()->for($this->owner)->pending('mpu-entry')->create(['edition_id' => $this->edition->id, 'category_id' => $this->category->id]);
        $this->postJson(route('uploads.verification.parts.sign', $entryUpload), ['partNumber' => 1])->assertNotFound();

        $this->actingAs($this->entries[1]->user);
        $start()->assertNotFound();

        $request->forceFill(['due_at' => now()->subMinute()])->save();
        $this->actingAs($this->owner);
        $start()->assertUnprocessable()->assertJsonValidationErrors('file');
    });

    it('shows the entrant what is asked and takes the hand-in', function () {
        $request = askForProof();

        $this->actingAs($this->owner)->get(route('account.verification.show', $request))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('User/Verification')
                ->where('request.acceptsFiles', true)
                ->where('request.items', ['RAW file', 'Original, unedited file'])
                ->where('entry.code', $this->entry->code)
                ->has('files', 0)
                ->where('rules.maxFiles', 20));

        $this->post(route('account.verification.submit', $request))->assertSessionHasErrors('files');

        verificationFile($request);
        $this->post(route('account.verification.submit', $request), ['notes' => 'Shot on a D850.'])->assertSessionHas('status', 'verification-submitted');

        expect($request->fresh())->status->toBe(VerificationStatus::Submitted)->user_notes->toBe('Shot on a D850.');

        $this->actingAs($this->entries[1]->user)->get(route('account.verification.show', $request))->assertNotFound();
        $this->post(route('account.verification.submit', $request))->assertNotFound();
    });

    it('expires requests that were not answered in time', function () {
        $request = askForProof();
        $this->travel(6)->days();

        $this->artisan('verification:expire')->assertSuccessful();

        expect($request->fresh()->status)->toBe(VerificationStatus::Expired);
    });

    it('lets staff compare the files and decide', function () {
        $entryUpload = Upload::factory()->for($this->owner)->status(UploadStatus::Ready)->create([
            'edition_id' => $this->edition->id, 'category_id' => $this->category->id,
            'meta' => ['camera_make' => 'NIKON', 'camera_model' => 'D850', 'iso' => 200],
        ]);
        $this->entry->images()->create(['upload_id' => $entryUpload->id, 'position' => 1]);
        $request = askForProof();
        $file = verificationFile($request, ['meta' => ['camera_make' => 'NIKON', 'camera_model' => 'Z9', 'iso' => 200]]);

        $this->actingAs($this->manager)->get(route('admin.verification.show', $request))->assertOk()
            ->assertSee('DSC_0001.NEF')->assertSee('D850')->assertSee('Z9')->assertSee('EXIF comparison');

        $this->get(route('admin.verification.download', [$request, $file]))->assertRedirectContains('https://signed.test/');
        $this->assertDatabaseHas('activity_log', ['event' => 'file_downloaded', 'subject_id' => $request->id]);

        $this->post(route('admin.verification.decide', $request), ['decision' => 'failed'])->assertSessionHasErrors('reason');
        $this->post(route('admin.verification.decide', $request), ['decision' => 'failed', 'reason' => 'The RAW file is from another camera.'])->assertSessionHas('status');

        expect($request->fresh()->status)->toBe(VerificationStatus::Failed)
            ->and($this->entry->fresh()->status)->toBe(EntryStatus::Disqualified)
            ->and($this->entry->fresh()->rejection_reason)->toBe('The RAW file is from another camera.');

        // Decided requests stay decided.
        $this->post(route('admin.verification.decide', $request), ['decision' => 'verified'])->assertSessionHasErrors('decision');
    });

    it('confirms a verified entry to the entrant', function () {
        $request = askForProof();

        $this->actingAs($this->manager)->post(route('admin.verification.decide', $request), ['decision' => 'verified'])->assertSessionHas('status');

        expect($request->fresh())->status->toBe(VerificationStatus::Verified)->decided_by->toBe($this->manager->id)
            ->and($this->entry->fresh()->status)->toBe(EntryStatus::Submitted);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'verification.accepted' && $mail->hasTo($this->owner->email));
    });
});

describe('appeals', function () {
    beforeEach(function () {
        app(ModerateEntry::class)->handle($this->entry, ModerationAction::Disqualify, $this->manager, 'Watermark on the image');
    });

    it('takes one appeal per disqualification within the window', function () {
        $appeal = fn () => $this->post(route('account.entries.appeal', $this->entry), ['reason' => 'The watermark was removed in the file I uploaded, please look again.']);

        $this->actingAs($this->owner);
        $appeal()->assertSessionHas('status', 'appeal-submitted');
        $appeal()->assertSessionHasErrors('reason');

        expect(Appeal::query()->count())->toBe(1);

        $this->actingAs($this->entries[1]->user)->post(route('account.entries.appeal', $this->entry), ['reason' => str_repeat('Not my entry. ', 3)])->assertNotFound();
        $this->post(route('account.entries.appeal', $this->entries[1]), ['reason' => str_repeat('Not disqualified. ', 3)])->assertSessionHasErrors('reason');
    });

    it('closes the window after the appeal period', function () {
        $this->travel(config('contest.appeal_days') + 1)->days();

        $this->actingAs($this->owner)->post(route('account.entries.appeal', $this->entry), ['reason' => 'Too late, but I would like to try anyway please.'])
            ->assertSessionHasErrors('reason');
    });

    it('restores the entry when an appeal is upheld', function () {
        $this->actingAs($this->owner)->post(route('account.entries.appeal', $this->entry), ['reason' => 'The watermark was removed in the file I uploaded, please look again.']);
        $appeal = Appeal::query()->sole();

        $this->actingAs($this->manager)->get(route('admin.appeals.index'))->assertOk()->assertSee($this->entry->code)->assertSee('Watermark on the image');
        $this->post(route('admin.appeals.decide', $appeal), ['outcome' => 'upheld'])->assertSessionHasErrors('decision');
        $this->post(route('admin.appeals.decide', $appeal), ['outcome' => 'upheld', 'decision' => 'Right — the file is clean.'])->assertSessionHas('status');

        expect($appeal->fresh()->status->value)->toBe('upheld')
            ->and($this->entry->fresh()->status)->toBe(EntryStatus::Submitted);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'appeal.decided' && $mail->hasTo($this->owner->email));

        $this->post(route('admin.appeals.decide', $appeal), ['outcome' => 'rejected', 'decision' => 'Changed my mind'])->assertSessionHasErrors('decision');
    });

    it('keeps the disqualification when an appeal is rejected', function () {
        $this->actingAs($this->owner)->post(route('account.entries.appeal', $this->entry), ['reason' => 'The watermark was removed in the file I uploaded, please look again.']);

        $this->actingAs($this->manager)->post(route('admin.appeals.decide', Appeal::query()->sole()), ['outcome' => 'rejected', 'decision' => 'The watermark is visible.']);

        expect($this->entry->fresh()->status)->toBe(EntryStatus::Disqualified);
    });

    it('offers the appeal in the entrant\'s entry list', function () {
        $this->actingAs($this->owner)->get(route('account.entries.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('entries.0.moderationReason', 'Watermark on the image')
                ->where('entries.0.appeal', null)
                ->where('entries.0.appealUntil', fn ($value) => $value !== null));
    });
});
