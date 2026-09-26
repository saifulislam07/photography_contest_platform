<?php

use App\Actions\Editions\ClearForcedEditionPhase;
use App\Actions\Editions\ForceEditionPhase;
use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Enums\EditionPhase;
use App\Events\EditionPhaseChanged;
use App\Models\Edition;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

function editionWithTimeline(string $timezone, array $localStarts): Edition
{
    $edition = Edition::factory()->create(['timezone' => $timezone]);
    app(SaveEditionPhaseWindows::class)->handle($edition, $localStarts);

    return $edition->refresh();
}

it('stays in draft until the first window starts', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $edition = editionWithTimeline('UTC', ['announced' => '2026-06-01 00:00']);

    expect($edition->current_phase)->toBe(EditionPhase::Draft);
});

it('switches phase at the exact local midnight in Asia/Dhaka (UTC+6)', function () {
    $this->travelTo('2026-10-01 00:00:00');
    // 2027-01-01 00:00 in Dhaka is 2026-12-31 18:00 UTC.
    $edition = editionWithTimeline('Asia/Dhaka', [
        'announced' => '2026-09-01 00:00',
        'early_bird' => '2027-01-01 00:00',
    ]);

    expect($edition->phaseWindows()->where('phase', 'early_bird')->sole()->starts_at->toDateTimeString())
        ->toBe('2026-12-31 18:00:00');

    $this->travelTo('2026-12-31 17:59:59');
    $this->artisan('editions:sync-phase')->assertSuccessful();
    expect($edition->refresh()->current_phase)->toBe(EditionPhase::Announced);

    $this->travelTo('2026-12-31 18:00:00');
    $this->artisan('editions:sync-phase')->assertSuccessful();
    expect($edition->refresh()->current_phase)->toBe(EditionPhase::EarlyBird);
});

it('respects daylight saving time in America/New_York', function () {
    $this->travelTo('2026-01-01 00:00:00');
    // Winter: EST (UTC-5). Summer: EDT (UTC-4).
    $edition = editionWithTimeline('America/New_York', [
        'early_bird' => '2027-01-15 09:00',
        'regular' => '2027-07-15 09:00',
    ]);

    $starts = $edition->phaseWindows->mapWithKeys(fn ($w) => [$w->phase->value => $w->starts_at->toDateTimeString()]);

    expect($starts['early_bird'])->toBe('2027-01-15 14:00:00')
        ->and($starts['regular'])->toBe('2027-07-15 13:00:00');

    $this->travelTo('2027-07-15 12:59:00');
    $this->artisan('editions:sync-phase');
    expect($edition->refresh()->current_phase)->toBe(EditionPhase::EarlyBird);

    $this->travelTo('2027-07-15 13:00:00');
    $this->artisan('editions:sync-phase');
    expect($edition->refresh()->current_phase)->toBe(EditionPhase::Regular);
});

it('walks through the whole lifecycle', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $timeline = [
        'announced' => '2026-02-01 00:00',
        'early_bird' => '2026-03-01 00:00',
        'regular' => '2026-04-01 00:00',
        'late' => '2026-05-01 00:00',
        'closed' => '2026-06-01 00:00',
        'judging' => '2026-06-15 00:00',
        'results' => '2026-08-01 00:00',
        'archived' => '2027-01-01 00:00',
    ];
    $edition = editionWithTimeline('UTC', $timeline);

    foreach ($timeline as $phase => $start) {
        $this->travelTo($start);
        $this->artisan('editions:sync-phase');
        expect($edition->refresh()->current_phase->value)->toBe($phase);
    }
});

it('fires EditionPhaseChanged once per change and logs it', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $edition = editionWithTimeline('UTC', ['announced' => '2026-02-01 00:00']);
    Event::fake([EditionPhaseChanged::class]);

    $this->travelTo('2026-02-01 00:00:00');
    $this->artisan('editions:sync-phase');
    $this->artisan('editions:sync-phase');

    Event::assertDispatchedTimes(EditionPhaseChanged::class, 1);
    Event::assertDispatched(fn (EditionPhaseChanged $e) => $e->edition->is($edition)
        && $e->from === EditionPhase::Draft
        && $e->to === EditionPhase::Announced
        && $e->forced === false);

    expect(Activity::where('event', 'phase_changed')->where('subject_id', $edition->id)->count())->toBe(1);
});

it('keeps a forced phase even when the schedule moves on', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $edition = editionWithTimeline('UTC', [
        'regular' => '2026-02-01 00:00',
        'late' => '2026-03-01 00:00',
        'closed' => '2026-04-01 00:00',
    ]);
    $manager = User::factory()->create();

    $this->travelTo('2026-03-31 12:00:00');
    $this->artisan('editions:sync-phase');
    expect($edition->refresh()->current_phase)->toBe(EditionPhase::Late);

    // Extend the deadline: force "late" past its scheduled end.
    app(ForceEditionPhase::class)->handle($edition, EditionPhase::Late, $manager, 'Deadline extended by 48h');

    $this->travelTo('2026-04-02 00:00:00');
    $this->artisan('editions:sync-phase');

    $edition->refresh();
    expect($edition->current_phase)->toBe(EditionPhase::Late)
        ->and($edition->forced_phase)->toBe(EditionPhase::Late)
        ->and($edition->forced_by)->toBe($manager->id)
        ->and($edition->forced_reason)->toBe('Deadline extended by 48h')
        ->and($edition->scheduledPhaseAt(now()))->toBe(EditionPhase::Closed);

    app(ClearForcedEditionPhase::class)->handle($edition, $manager);

    expect($edition->refresh()->current_phase)->toBe(EditionPhase::Closed)
        ->and($edition->forced_phase)->toBeNull();
});

it('applies a forced phase immediately and flags the event as forced', function () {
    $edition = Edition::factory()->create();
    Event::fake([EditionPhaseChanged::class]);

    app(ForceEditionPhase::class)->handle($edition, EditionPhase::Judging, User::factory()->create(), 'Testing forced flow');

    expect($edition->refresh()->current_phase)->toBe(EditionPhase::Judging);
    Event::assertDispatched(fn (EditionPhaseChanged $e) => $e->forced && $e->to === EditionPhase::Judging);
});

it('rejects phases out of order', function () {
    $edition = Edition::factory()->create(['timezone' => 'UTC']);

    app(SaveEditionPhaseWindows::class)->handle($edition, [
        'early_bird' => '2027-03-01 00:00',
        'regular' => '2027-02-01 00:00',
    ]);
})->throws(ValidationException::class, 'Regular must start after Early bird.');

it('rejects equal start dates', function () {
    $edition = Edition::factory()->create(['timezone' => 'UTC']);

    app(SaveEditionPhaseWindows::class)->handle($edition, [
        'early_bird' => '2027-03-01 00:00',
        'regular' => '2027-03-01 00:00',
    ]);
})->throws(ValidationException::class);

it('rejects scheduling the draft phase or unknown phases', function (string $phase) {
    $edition = Edition::factory()->create();

    app(SaveEditionPhaseWindows::class)->handle($edition, [$phase => '2027-03-01 00:00']);
})->throws(ValidationException::class)->with(['draft', 'voting']);

it('keeps the old timeline when validation fails', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $edition = editionWithTimeline('UTC', ['announced' => '2026-02-01 00:00']);

    try {
        app(SaveEditionPhaseWindows::class)->handle($edition, ['regular' => 'not a date']);
    } catch (ValidationException) {
        //
    }

    expect($edition->phaseWindows()->pluck('phase')->map->value->all())->toBe(['announced']);
});

it('reports the next phase change', function () {
    $this->travelTo('2026-01-01 00:00:00');
    $edition = editionWithTimeline('Asia/Dhaka', [
        'announced' => '2025-12-01 00:00',
        'early_bird' => '2026-02-01 00:00',
    ]);

    $next = $edition->nextPhaseWindowAfter(now());

    expect($next->phase)->toBe(EditionPhase::EarlyBird)
        ->and($next->starts_at->toDateTimeString())->toBe('2026-01-31 18:00:00');
});
