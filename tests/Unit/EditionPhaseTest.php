<?php

use App\Enums\EditionPhase;

it('accepts submissions only in the entry phases', function (EditionPhase $phase, bool $accepts) {
    expect($phase->acceptsSubmissions())->toBe($accepts);
})->with([
    [EditionPhase::Draft, false],
    [EditionPhase::Announced, false],
    [EditionPhase::EarlyBird, true],
    [EditionPhase::Regular, true],
    [EditionPhase::Late, true],
    [EditionPhase::Closed, false],
    [EditionPhase::Judging, false],
    [EditionPhase::Results, false],
    [EditionPhase::Archived, false],
]);

it('is public in every phase except draft', function () {
    expect(EditionPhase::Draft->isPublic())->toBeFalse();

    foreach (EditionPhase::schedulable() as $phase) {
        expect($phase->isPublic())->toBeTrue();
    }
});

it('orders phases chronologically and excludes draft from scheduling', function () {
    expect(EditionPhase::Draft->ordinal())->toBe(0)
        ->and(EditionPhase::Archived->ordinal())->toBe(8)
        ->and(EditionPhase::EarlyBird->ordinal())->toBeLessThan(EditionPhase::Regular->ordinal())
        ->and(EditionPhase::schedulable())->not->toContain(EditionPhase::Draft)
        ->and(EditionPhase::schedulable())->toHaveCount(8);
});

it('has a human label for every phase', function () {
    foreach (EditionPhase::cases() as $phase) {
        expect($phase->label())->toBeString()->not->toBeEmpty();
    }

    expect(EditionPhase::EarlyBird->label())->toBe('Early bird');
});
