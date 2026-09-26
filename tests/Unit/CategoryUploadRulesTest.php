<?php

use App\Data\CategoryUploadRules;
use App\Enums\CategoryType;
use App\Enums\ColorMode;

function singleRules(array $overrides = []): CategoryUploadRules
{
    return new CategoryUploadRules(...[
        'type' => CategoryType::Single,
        'allowedMimes' => ['image/jpeg'],
        'minLongEdgePx' => 2000,
        'maxLongEdgePx' => null,
        'maxFileMb' => 30,
        'colorMode' => ColorMode::Any,
        'maxEntriesPerUser' => 5,
        ...$overrides,
    ]);
}

it('accepts only the allowed MIME types, case-insensitively', function () {
    $rules = singleRules(['allowedMimes' => ['image/jpeg', 'image/png']]);

    expect($rules->allowsMime('image/jpeg'))->toBeTrue()
        ->and($rules->allowsMime('IMAGE/PNG'))->toBeTrue()
        ->and($rules->allowsMime('image/tiff'))->toBeFalse()
        ->and($rules->allowsMime('application/pdf'))->toBeFalse();
});

it('enforces the maximum file size in bytes', function () {
    $rules = singleRules(['maxFileMb' => 30]);

    expect($rules->maxFileBytes())->toBe(31_457_280)
        ->and($rules->allowsFileSize(31_457_280))->toBeTrue()
        ->and($rules->allowsFileSize(31_457_281))->toBeFalse()
        ->and($rules->allowsFileSize(0))->toBeFalse();
});

it('checks the long edge whatever the orientation', function () {
    $rules = singleRules(['minLongEdgePx' => 2000, 'maxLongEdgePx' => 6000]);

    expect($rules->allowsDimensions(2000, 1000))->toBeTrue()   // landscape at the limit
        ->and($rules->allowsDimensions(1000, 2000))->toBeTrue() // portrait at the limit
        ->and($rules->allowsDimensions(1999, 1999))->toBeFalse()
        ->and($rules->allowsDimensions(6001, 100))->toBeFalse()
        ->and($rules->dimensionErrors(1500, 1000))->toBe(['The long edge is 1500px; it must be at least 2000px.'])
        ->and($rules->dimensionErrors(7000, 1000))->toBe(['The long edge is 7000px; it must be at most 6000px.']);
});

it('has no upper dimension limit when none is set', function () {
    expect(singleRules(['maxLongEdgePx' => null])->allowsDimensions(20000, 15000))->toBeTrue();
});

it('reports declared-file problems in plain language', function () {
    $rules = singleRules(['allowedMimes' => ['image/jpeg', 'image/png'], 'maxFileMb' => 1]);

    expect($rules->declaredFileErrors('image/jpeg', 500_000))->toBe([])
        ->and($rules->declaredFileErrors('image/gif', 2_000_000))->toBe([
            'This file type is not accepted. Allowed: JPEG, PNG.',
            'The file is larger than the 1 MB limit.',
        ])
        ->and($rules->declaredFileErrors('image/jpeg', 0))->toBe(['The file is empty.']);
});

it('requires exactly one image for single-image categories', function () {
    $rules = singleRules();

    expect($rules->minImages())->toBe(1)
        ->and($rules->maxImages())->toBe(1)
        ->and($rules->allowsImageCount(1))->toBeTrue()
        ->and($rules->allowsImageCount(2))->toBeFalse();
});

it('uses the series bounds for series categories', function () {
    $rules = singleRules(['type' => CategoryType::Series, 'seriesMinImages' => 3, 'seriesMaxImages' => 6]);

    expect($rules->allowsImageCount(2))->toBeFalse()
        ->and($rules->allowsImageCount(3))->toBeTrue()
        ->and($rules->allowsImageCount(6))->toBeTrue()
        ->and($rules->allowsImageCount(7))->toBeFalse();
});

it('exports the shape the browser pre-check needs', function () {
    $rules = singleRules(['colorMode' => ColorMode::Monochrome, 'allowsAiAssisted' => true]);

    expect($rules->toArray())->toBe([
        'type' => 'single',
        'allowedMimes' => ['image/jpeg'],
        'minLongEdgePx' => 2000,
        'maxLongEdgePx' => null,
        'maxFileBytes' => 31_457_280,
        'colorMode' => 'monochrome',
        'minImages' => 1,
        'maxImages' => 1,
        'maxEntriesPerUser' => 5,
        'allowsAiAssisted' => true,
    ]);
});
