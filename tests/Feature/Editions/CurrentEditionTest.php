<?php

use App\Actions\Editions\ActivateEdition;
use App\Enums\EditionPhase;
use App\Models\Edition;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('returns null when no edition is active', function () {
    Edition::factory()->create();

    expect(current_edition())->toBeNull();
});

it('returns the active edition with its phase and next change', function () {
    $this->travelTo('2026-03-15 00:00:00');
    $edition = Edition::factory()
        ->withWindows(['early_bird' => '2026-03-01 00:00:00', 'regular' => '2026-04-01 00:00:00'])
        ->create(['name' => 'Photo Awards 2026', 'year' => 2026, 'timezone' => 'Asia/Dhaka']);
    app(ActivateEdition::class)->handle($edition);

    $current = current_edition();

    expect($current->id)->toBe($edition->id)
        ->and($current->phase)->toBe(EditionPhase::EarlyBird)
        ->and($current->acceptsSubmissions())->toBeTrue()
        ->and($current->nextPhase)->toBe(EditionPhase::Regular)
        ->and($current->nextPhaseAt->toIso8601ZuluString())->toBe('2026-04-01T00:00:00Z');
});

it('caches the lookup and busts the cache when the edition changes', function () {
    $edition = Edition::factory()->active()->create(['name' => 'Old name']);

    expect(current_edition()->name)->toBe('Old name');

    DB::enableQueryLog();
    current_edition();
    expect(DB::getQueryLog())->toBeEmpty();

    $edition->update(['name' => 'New name']);

    expect(current_edition()->name)->toBe('New name');
});

it('busts the cache when the phase changes', function () {
    $this->travelTo('2026-01-01 00:00:00');
    Edition::factory()->active()->withWindows(['announced' => '2026-02-01 00:00:00'])->create();

    expect(current_edition()->phase)->toBe(EditionPhase::Draft);

    $this->travelTo('2026-02-01 00:00:00');
    $this->artisan('editions:sync-phase');

    expect(current_edition()->phase)->toBe(EditionPhase::Announced);
});

it('shares the current edition with every Inertia page', function () {
    $this->travelTo('2026-03-15 00:00:00');
    $edition = Edition::factory()
        ->withWindows(['early_bird' => '2026-03-01 00:00:00', 'regular' => '2026-04-01 00:00:00'])
        ->create(['name' => 'Photo Awards 2026', 'year' => 2026, 'timezone' => 'Asia/Dhaka']);
    app(ActivateEdition::class)->handle($edition);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('edition.name', 'Photo Awards 2026')
        ->where('edition.year', 2026)
        ->where('edition.phase', 'early_bird')
        ->where('edition.phaseLabel', 'Early bird')
        ->where('edition.acceptsSubmissions', true)
        ->where('edition.nextPhase', 'regular')
        ->where('edition.nextPhaseAt', '2026-04-01T00:00:00Z')
        ->where('edition.timezone', 'Asia/Dhaka')
    );
});

it('shares a null edition when none is active', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('edition', null));
});
