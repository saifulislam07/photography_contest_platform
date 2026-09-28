<?php

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Models\User;
use App\Settings\ModerationSettings;

require_once __DIR__.'/OperationsTestSupport.php';

it('filters the activity log for managers and hides it from finance', function () {
    $manager = opsStaff(Role::ContestManager);
    $target = User::factory()->create();

    activity('users')->causedBy($manager)->performedOn($target)->event('blocked')->withProperties(['reason' => 'Spam'])->log('Blocked a spammer');
    activity('payments')->event('reconciled')->log('Nightly reconciliation');

    $this->actingAs($manager)->get(route('admin.activity.index', ['log' => 'users']))
        ->assertOk()->assertSee('Blocked a spammer')->assertDontSee('Nightly reconciliation');

    $this->actingAs($manager)->get(route('admin.activity.index', ['causer' => $manager->email]))
        ->assertSee('Blocked a spammer')->assertDontSee('Nightly reconciliation');

    $this->actingAs(opsStaff(Role::Finance))->get(route('admin.activity.index'))->assertForbidden();
});

it('shows submission widgets for the active edition by permission', function () {
    fakePrivateMedia();
    $edition = emailEdition(now()->addDays(20)->toDateTimeString());
    $user = User::factory()->create();
    $entry = entryFor($user, $edition, EntryStatus::Submitted);
    entryFor($user, $edition, EntryStatus::Draft);
    $order = paidOrderFor($user, $edition, [$entry], 'BDT', 120000);

    $this->actingAs(opsStaff(Role::SuperAdmin))->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Submitted entries')
        ->assertSee('Duplicate flags to review')
        ->assertSee($order->number)
        ->assertSee('BDT 1,200');

    // Contest managers see entries but not sales.
    $this->actingAs(opsStaff(Role::ContestManager))->get(route('admin.dashboard'))
        ->assertOk()->assertSee('Submitted entries')->assertDontSee($order->number);
});

it('edits the moderation reason templates', function () {
    $this->actingAs(opsStaff(Role::SuperAdmin))
        ->put(route('admin.settings.moderation.update'), ['reject_reasons' => "Too small\n\n  Blurry  ", 'disqualify_reasons' => 'Stolen'])
        ->assertRedirect();

    $settings = app(ModerationSettings::class)->refresh();
    expect($settings->reject_reasons)->toBe(['Too small', 'Blurry'])->and($settings->disqualify_reasons)->toBe(['Stolen']);
});
