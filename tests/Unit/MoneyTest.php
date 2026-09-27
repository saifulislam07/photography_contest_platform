<?php

use App\Data\Money;

it('adds, subtracts and multiplies in minor units', function () {
    $a = new Money(1050, 'USD');

    expect($a->add(new Money(250, 'USD'))->amount)->toBe(1300)
        ->and($a->subtract(new Money(2000, 'USD'))->amount)->toBe(-950)
        ->and($a->multiply(3)->amount)->toBe(3150);
});

it('rounds percentages half up to the minor unit', function (int $amount, float $percent, int $expected) {
    expect((new Money($amount, 'USD'))->percentage($percent)->amount)->toBe($expected);
})->with([
    '15% of 33.33 = 4.9995 → 5.00' => [3333, 15, 500],
    '10% of 0.05 = 0.005 → 0.01' => [5, 10, 1],
    '10% of 0.04 = 0.004 → 0.00' => [4, 10, 0],
    '33% of 100.00' => [10000, 33, 3300],
    '12.5% of 1.00 = 0.125 → 0.13' => [100, 12.5, 13],
    '100%' => [2599, 100, 2599],
]);

it('refuses to mix currencies', function () {
    (new Money(100, 'USD'))->add(new Money(100, 'BDT'));
})->throws(InvalidArgumentException::class);

it('refuses unknown currencies', function () {
    new Money(100, 'EUR');
})->throws(InvalidArgumentException::class);

it('formats amounts, dropping zero decimals', function () {
    expect((new Money(2500, 'USD'))->format())->toBe('USD 25')
        ->and((new Money(1250, 'USD'))->format())->toBe('USD 12.50')
        ->and((new Money(250000, 'BDT'))->format())->toBe('BDT 2,500')
        ->and(Money::fromMajor('12.5', 'USD')->amount)->toBe(1250)
        ->and(Money::fromMajor('0.015', 'USD')->amount)->toBe(2);
});

it('compares and clamps', function () {
    $small = new Money(100, 'BDT');
    $big = new Money(900, 'BDT');

    expect($small->min($big))->toBe($small)
        ->and($small->max($big))->toBe($big)
        ->and(Money::zero('BDT')->isZero())->toBeTrue()
        ->and($small->equals(new Money(100, 'BDT')))->toBeTrue();
});
