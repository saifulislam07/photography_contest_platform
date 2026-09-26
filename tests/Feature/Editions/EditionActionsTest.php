<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\CloneEdition;
use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Data\EditionSettings;
use App\Enums\EditionPhase;
use App\Models\Edition;
use Illuminate\Validation\ValidationException;

it('keeps exactly one edition active', function () {
    [$a, $b, $c] = Edition::factory()->count(3)->create();

    app(ActivateEdition::class)->handle($a);
    app(ActivateEdition::class)->handle($b);

    expect(Edition::active()->pluck('id')->all())->toBe([$b->id])
        ->and($a->refresh()->is_active)->toBeFalse();

    app(ActivateEdition::class)->handle($c);
    app(ActivateEdition::class)->handle($c);

    expect(Edition::active()->pluck('id')->all())->toBe([$c->id]);
});

it('syncs the phase when an edition is activated', function () {
    $this->travelTo('2026-05-01 00:00:00');
    $edition = Edition::factory()->withWindows(['early_bird' => '2026-04-01 00:00:00'])->create();

    expect($edition->current_phase)->toBe(EditionPhase::Draft);

    app(ActivateEdition::class)->handle($edition);

    expect($edition->refresh()->current_phase)->toBe(EditionPhase::EarlyBird);
});

it('clones an edition into next year as an inactive draft', function () {
    $this->travelTo('2026-05-01 00:00:00');
    $source = Edition::factory()->create([
        'name' => 'Photo Awards 2026',
        'year' => 2026,
        'timezone' => 'Asia/Dhaka',
        'default_currency' => 'BDT',
        'settings' => ['entries_editable_after_submission' => true, 'minimum_age' => 16],
    ]);
    app(SaveEditionPhaseWindows::class)->handle($source, [
        'announced' => '2026-02-01 00:00',
        'early_bird' => '2026-03-01 09:30',
        'archived' => '2027-01-15 00:00',
    ]);
    app(ActivateEdition::class)->handle($source);

    $clone = app(CloneEdition::class)->handle($source->refresh());

    expect($clone->name)->toBe('Photo Awards 2027')
        ->and($clone->year)->toBe(2027)
        ->and($clone->slug)->toBe('photo-awards-2027')
        ->and($clone->timezone)->toBe('Asia/Dhaka')
        ->and($clone->default_currency)->toBe('BDT')
        ->and($clone->is_active)->toBeFalse()
        ->and($clone->current_phase)->toBe(EditionPhase::Draft)
        ->and($clone->settings)->toEqual(new EditionSettings(entriesEditableAfterSubmission: true, minimumAge: 16));

    $local = $clone->phaseWindows()->get()
        ->mapWithKeys(fn ($w) => [$w->phase->value => $clone->toLocal($w->starts_at)->format('Y-m-d H:i')])
        ->all();

    expect($local)->toBe([
        'announced' => '2027-02-01 00:00',
        'early_bird' => '2027-03-01 09:30',
        'archived' => '2028-01-15 00:00',
    ]);

    // The source is untouched and still the active one.
    expect($source->refresh()->is_active)->toBeTrue()
        ->and($source->phaseWindows()->count())->toBe(3);
});

it('keeps local wall-clock times when cloning across a DST change', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $source = Edition::factory()->create(['year' => 2026, 'timezone' => 'Europe/London']);
    // 2026-03-29 is the UK DST switch day; 2027's is 2027-03-28.
    app(SaveEditionPhaseWindows::class)->handle($source, ['early_bird' => '2026-03-28 12:00']);

    $clone = app(CloneEdition::class)->handle($source->refresh());
    $window = $clone->phaseWindows()->sole();

    expect($clone->toLocal($window->starts_at)->format('Y-m-d H:i'))->toBe('2027-03-28 12:00')
        ->and($window->starts_at->toDateTimeString())->toBe('2027-03-28 11:00:00'); // BST (UTC+1)
});

it('shifts 29 February to 28 February when cloning', function () {
    $this->travelTo('2027-01-01 00:00:00');
    $source = Edition::factory()->create(['year' => 2028, 'timezone' => 'UTC']);
    app(SaveEditionPhaseWindows::class)->handle($source, ['late' => '2028-02-29 10:00']);

    $clone = app(CloneEdition::class)->handle($source->refresh());

    expect($clone->phaseWindows()->sole()->starts_at->toDateTimeString())->toBe('2029-02-28 10:00:00');
});

it('refuses to clone when next year already exists', function () {
    $source = Edition::factory()->create(['year' => 2040]);
    Edition::factory()->create(['year' => 2041]);

    app(CloneEdition::class)->handle($source);
})->throws(ValidationException::class, 'An edition for 2041 already exists.');

it('appends the year to names without one', function () {
    $source = Edition::factory()->create(['name' => 'Global Photo Prize', 'year' => 2050]);

    expect(app(CloneEdition::class)->handle($source)->name)->toBe('Global Photo Prize 2051');
});
