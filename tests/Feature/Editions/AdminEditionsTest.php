<?php

use App\Enums\EditionPhase;
use App\Enums\Role;
use App\Models\Edition;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

function staff(Role $role): User
{
    return User::factory()->withRole($role)->withTwoFactor()->create();
}

function validEditionData(array $overrides = []): array
{
    return [
        'name' => 'Photo Awards 2031',
        'year' => 2031,
        'timezone' => 'Asia/Dhaka',
        'default_currency' => 'USD',
        'settings' => ['entries_editable_after_submission' => '1', 'minimum_age' => '16'],
        ...$overrides,
    ];
}

it('lists editions for contest managers', function () {
    Edition::factory()->create(['name' => 'Visible Edition']);

    $this->actingAs(staff(Role::ContestManager))
        ->get(route('admin.editions.index'))
        ->assertOk()
        ->assertSee('Visible Edition');
});

it('forbids roles without editions permissions', function (Role $role) {
    $edition = Edition::factory()->create();
    $user = staff($role);

    $this->actingAs($user)->get(route('admin.editions.index'))->assertForbidden();
    $this->actingAs($user)->post(route('admin.editions.activate', $edition))->assertForbidden();
    $this->actingAs($user)->post(route('admin.editions.force-phase', $edition), ['phase' => 'late', 'reason' => 'Nope nope'])->assertForbidden();
})->with([Role::Finance, Role::Support]);

it('creates an edition, saving settings and logging the change', function () {
    $this->actingAs(staff(Role::ContestManager))
        ->post(route('admin.editions.store'), validEditionData())
        ->assertRedirect();

    $edition = Edition::sole();

    expect($edition->slug)->toBe('photo-awards-2031')
        ->and($edition->settings->entriesEditableAfterSubmission)->toBeTrue()
        ->and($edition->settings->minimumAge)->toBe(16)
        ->and($edition->current_phase)->toBe(EditionPhase::Draft)
        ->and(Activity::where('subject_type', $edition->getMorphClass())->where('event', 'created')->exists())->toBeTrue();
});

it('validates the edition form', function (array $overrides, string $field) {
    Edition::factory()->create(['year' => 2031]);

    $this->actingAs(staff(Role::ContestManager))
        ->post(route('admin.editions.store'), validEditionData($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'duplicate year' => [[], 'year'],
    'bad timezone' => [['year' => 2032, 'timezone' => 'Mars/Olympus'], 'timezone'],
    'bad currency' => [['year' => 2032, 'default_currency' => 'EUR'], 'default_currency'],
]);

it('saves the timeline from local edition time and converts it to UTC', function () {
    $edition = Edition::factory()->create(['timezone' => 'Asia/Dhaka']);

    $this->actingAs(staff(Role::ContestManager))
        ->put(route('admin.editions.timeline.update', $edition), ['phases' => [
            'announced' => '2031-01-10T09:00',
            'early_bird' => '2031-02-01T00:00',
            'regular' => '',
        ]])
        ->assertRedirect(route('admin.editions.show', $edition));

    expect($edition->phaseWindows()->pluck('starts_at', 'phase')->map->toDateTimeString()->all())->toBe([
        'announced' => '2031-01-10 03:00:00',
        'early_bird' => '2031-01-31 18:00:00',
    ]);
});

it('shows timeline validation errors per phase', function () {
    $edition = Edition::factory()->create();

    $this->actingAs(staff(Role::ContestManager))
        ->put(route('admin.editions.timeline.update', $edition), ['phases' => [
            'early_bird' => '2031-02-01T00:00',
            'regular' => '2031-01-01T00:00',
        ]])
        ->assertSessionHasErrors('phases.regular');
});

it('shows dates in the edition timezone and marks them for local-time rendering', function () {
    $this->travelTo('2030-01-01 00:00:00');
    $edition = Edition::factory()->withWindows(['announced' => '2031-01-10 03:00:00'])->create(['timezone' => 'Asia/Dhaka']);

    $this->actingAs(staff(Role::ContestManager))
        ->get(route('admin.editions.show', $edition))
        ->assertOk()
        ->assertSee('Fri 10 Jan 2031, 09:00')
        ->assertSee('datetime="2031-01-10T03:00:00Z"', false)
        ->assertSee('data-local-time', false);
});

it('activates, clones and forces phases through the admin', function () {
    $manager = staff(Role::ContestManager);
    $edition = Edition::factory()->create(['year' => 2033, 'name' => 'Photo Awards 2033']);

    $this->actingAs($manager)->post(route('admin.editions.activate', $edition))->assertRedirect();
    expect($edition->refresh()->is_active)->toBeTrue();

    $this->actingAs($manager)->post(route('admin.editions.clone', $edition))->assertRedirect();
    expect(Edition::where('year', 2034)->value('name'))->toBe('Photo Awards 2034');

    $this->actingAs($manager)
        ->post(route('admin.editions.force-phase', $edition), ['phase' => 'late', 'reason' => 'Deadline extension'])
        ->assertRedirect();

    $edition->refresh();
    expect($edition->forced_phase)->toBe(EditionPhase::Late)
        ->and($edition->forced_by)->toBe($manager->id);

    $this->actingAs($manager)->get(route('admin.editions.show', $edition))
        ->assertSee('Phase manually forced to Late entry')
        ->assertSee('Deadline extension')
        ->assertSee($manager->name);

    $this->actingAs($manager)->delete(route('admin.editions.clear-phase', $edition))->assertRedirect();
    expect($edition->refresh()->forced_phase)->toBeNull();
});

it('requires a reason to force a phase', function () {
    $edition = Edition::factory()->create();

    $this->actingAs(staff(Role::ContestManager))
        ->post(route('admin.editions.force-phase', $edition), ['phase' => 'late', 'reason' => ''])
        ->assertSessionHasErrors('reason');

    expect($edition->refresh()->forced_phase)->toBeNull();
});

it('will not delete the active edition', function () {
    $edition = Edition::factory()->active()->create();

    $this->actingAs(staff(Role::ContestManager))
        ->delete(route('admin.editions.destroy', $edition))
        ->assertSessionHasErrors('edition');

    expect($edition->refresh()->trashed())->toBeFalse();
});

it('soft deletes an inactive edition', function () {
    $edition = Edition::factory()->create();

    $this->actingAs(staff(Role::ContestManager))->delete(route('admin.editions.destroy', $edition))->assertRedirect();

    expect(Edition::withTrashed()->find($edition->id)->trashed())->toBeTrue();
});
