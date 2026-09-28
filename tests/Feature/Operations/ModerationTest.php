<?php

use App\Actions\Moderation\ModerateEntry;
use App\Enums\EntryStatus;
use App\Enums\ModerationAction;
use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Mail\TemplateMail;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/OperationsTestSupport.php';

beforeEach(function () {
    Mail::fake();
    fakePrivateMedia();
    $this->edition = emailEdition(now()->addDays(30)->toDateTimeString());
    $this->photographer = User::factory()->create(['email' => 'entrant@example.com']);
    $this->entry = entryFor($this->photographer, $this->edition, EntryStatus::Submitted);
});

it('rejects a submitted entry with a reason, logs it and emails the entrant', function () {
    $manager = opsStaff(Role::ContestManager);

    $this->actingAs($manager)
        ->post(route('admin.entries.moderate', $this->entry), ['action' => 'reject', 'reason' => 'Does not fit the brief.'])
        ->assertRedirect(route('admin.entries.show', $this->entry));

    $entry = $this->entry->fresh();
    expect($entry->status)->toBe(EntryStatus::Rejected)
        ->and($entry->rejection_reason)->toBe('Does not fit the brief.')
        ->and($entry->moderated_by)->toBe($manager->id);

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'entry.rejected'
        && $mail->hasTo('entrant@example.com') && $mail->data['reason'] === 'Does not fit the brief.');

    $log = Activity::query()->where('log_name', 'moderation')->sole();
    expect($log->causer_id)->toBe($manager->id)
        ->and($log->properties['reason'])->toBe('Does not fit the brief.')
        ->and($log->properties['from'])->toBe('submitted');
});

it('requires a reason and a valid status for every action', function () {
    $manager = opsStaff(Role::ContestManager);

    $this->actingAs($manager)->post(route('admin.entries.moderate', $this->entry), ['action' => 'disqualify', 'reason' => ''])
        ->assertSessionHasErrors('reason');

    $draft = entryFor($this->photographer, $this->edition, EntryStatus::Draft);
    $this->actingAs($manager)->post(route('admin.entries.moderate', $draft), ['action' => 'reject', 'reason' => 'x'])
        ->assertSessionHasErrors('action');

    $this->actingAs($manager)->post(route('admin.entries.moderate', $this->entry), ['action' => 'restore', 'reason' => 'x'])
        ->assertSessionHasErrors('action');

    expect($this->entry->fresh()->status)->toBe(EntryStatus::Submitted)
        ->and($draft->fresh()->status)->toBe(EntryStatus::Draft);
    Mail::assertNothingQueued();
});

it('checks the moderation permission of each role', function (Role $role, int $status) {
    $this->actingAs(opsStaff($role))
        ->post(route('admin.entries.moderate', $this->entry), ['action' => 'disqualify', 'reason' => 'Rule breach'])
        ->assertStatus($status);
})->with([
    'support (view only)' => [Role::Support, 403],
    'finance (view only)' => [Role::Finance, 403],
    'contest manager' => [Role::ContestManager, 302],
]);

it('keeps photographers and judges out of the admin entries', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->withTwoFactor()->create())
        ->get(route('admin.entries.index'))
        ->assertForbidden();
})->with([Role::Photographer, Role::Judge]);

it('restores and withdraws entries', function () {
    $manager = opsStaff(Role::ContestManager);
    $moderate = app(ModerateEntry::class);

    $moderate->handle($this->entry, ModerationAction::Disqualify, $manager, 'Published before');
    $moderate->handle($this->entry, ModerationAction::Restore, $manager, 'Checked again — it was not.');

    expect($this->entry->fresh()->status)->toBe(EntryStatus::Submitted)
        ->and($this->entry->fresh()->rejection_reason)->toBeNull();

    $moderate->handle($this->entry, ModerationAction::Withdraw, $manager, 'Entrant asked by email');

    expect($this->entry->fresh()->status)->toBe(EntryStatus::Withdrawn)
        ->and($this->entry->fresh()->withdrawn_at)->not->toBeNull();

    Mail::assertQueued(TemplateMail::class, 3);
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'entry.withdrawn');
});

it('prompts for a refund when a paid entry is rejected', function () {
    $order = paidOrderFor($this->photographer, $this->edition, [$this->entry]);

    $this->actingAs(opsStaff(Role::SuperAdmin))
        ->post(route('admin.entries.moderate', $this->entry), ['action' => 'reject', 'reason' => 'Watermark'])
        ->assertSessionHas('refundPrompt', ['number' => $order->number, 'url' => route('admin.orders.show', $order)]);
});

it('applies bulk actions and reports skipped entries', function () {
    $second = entryFor($this->photographer, $this->edition, EntryStatus::Submitted);
    $draft = entryFor($this->photographer, $this->edition, EntryStatus::Draft);

    $this->actingAs(opsStaff(Role::ContestManager))
        ->post(route('admin.entries.bulk'), ['ids' => [$this->entry->id, $second->id, $draft->id], 'action' => 'reject', 'reason' => 'Off topic'])
        ->assertSessionHas('status', fn (string $message) => str_contains($message, '2 entries rejected') && str_contains($message, $draft->code));

    expect($this->entry->fresh()->status)->toBe(EntryStatus::Rejected)
        ->and($second->fresh()->status)->toBe(EntryStatus::Rejected)
        ->and($draft->fresh()->status)->toBe(EntryStatus::Draft);

    $this->actingAs(opsStaff(Role::Support))
        ->post(route('admin.entries.bulk'), ['ids' => [$this->entry->id], 'action' => 'restore', 'reason' => 'x'])
        ->assertForbidden();
});

it('lists entries and shows the detail page with signed image URLs', function () {
    $upload = Upload::factory()->for($this->photographer)->status(UploadStatus::Ready)
        ->create(['edition_id' => $this->edition->id, 'category_id' => $this->entry->category_id, 'meta' => ['camera_make' => 'Nikon', 'camera_model' => 'Z8', 'gps_present' => true]]);
    $this->entry->images()->create(['upload_id' => $upload->id, 'position' => 1]);

    $support = opsStaff(Role::Support);

    $this->actingAs($support)->get(route('admin.entries.index', ['status' => 'submitted']))
        ->assertOk()->assertSee($this->entry->code)->assertSee('https://signed.test/', false);

    $this->actingAs($support)->get(route('admin.entries.show', $this->entry))
        ->assertOk()->assertSee('Nikon Z8')->assertSee('Yes (stripped)')->assertDontSee('Moderate');
});

it('queues duplicate flags for review and closes them', function () {
    $other = User::factory()->create();
    $mine = Upload::factory()->for($this->photographer)->status(UploadStatus::Ready)->create(['edition_id' => $this->edition->id, 'category_id' => $this->entry->category_id]);
    $theirs = Upload::factory()->for($other)->status(UploadStatus::Ready)->create(['edition_id' => $this->edition->id, 'category_id' => $this->entry->category_id]);
    $this->entry->images()->create(['upload_id' => $mine->id, 'position' => 1]);

    $flag = UploadDuplicate::query()->create(['upload_id' => $mine->id, 'matched_upload_id' => $theirs->id, 'distance' => 0, 'exact' => true, 'same_user' => false]);
    $second = UploadDuplicate::query()->create(['upload_id' => $theirs->id, 'matched_upload_id' => $mine->id, 'distance' => 3, 'exact' => false, 'same_user' => false]);

    $manager = opsStaff(Role::ContestManager);

    $this->actingAs($manager)->get(route('admin.duplicates.index'))->assertOk()->assertSee('Identical file')->assertSee($this->entry->code);
    $this->actingAs($manager)->get(route('admin.entries.index', ['duplicates' => 1]))->assertSee($this->entry->code);

    // Support can look but not decide.
    $this->actingAs(opsStaff(Role::Support))->post(route('admin.duplicates.dismiss', $flag))->assertForbidden();

    $this->actingAs($manager)->post(route('admin.duplicates.dismiss', $flag))->assertRedirect();
    expect($flag->fresh()->review_outcome)->toBe('not_duplicate')->and($flag->fresh()->reviewed_by)->toBe($manager->id);

    // Acting on the entry closes the remaining flags.
    app(ModerateEntry::class)->handle($this->entry, ModerationAction::Disqualify, $manager, 'Copied image');
    expect($second->fresh()->review_outcome)->toBe('actioned');

    $this->actingAs($manager)->get(route('admin.entries.index', ['duplicates' => 1]))->assertDontSee($this->entry->code);
});
