<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Entries\EntryRules;
use App\Actions\Entries\SaveEntry;
use App\Data\EntryData;
use App\Data\EntryImageData;
use App\Enums\AiDeclaration;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Every rule of App\Actions\Entries\EntryRules (Phase 9, requirement 4).
 */
function rulesEdition(EditionPhase $phase = EditionPhase::EarlyBird): Edition
{
    $edition = Edition::factory()->create();
    app(ActivateEdition::class)->handle($edition);
    $edition->forceFill(['current_phase' => $phase])->save();

    return $edition;
}

function readyUpload(User $user, Category $category, UploadStatus $status = UploadStatus::Ready): Upload
{
    return Upload::factory()->for($user)->status($status)->create([
        'edition_id' => $category->edition_id,
        'category_id' => $category->id,
    ]);
}

/**
 * @param  list<Upload>  $uploads
 */
function entryData(array $uploads, array $overrides = []): EntryData
{
    return new EntryData(
        title: $overrides['title'] ?? 'A title',
        statement: $overrides['statement'] ?? null,
        aiDeclaration: $overrides['ai'] ?? AiDeclaration::None,
        editingDeclarationAccepted: $overrides['accepted'] ?? true,
        images: array_map(fn (Upload $upload) => new EntryImageData($upload->id), $uploads),
    );
}

/**
 * @return array<string, list<string>>
 */
function ruleErrors(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

beforeEach(function () {
    $this->edition = rulesEdition();
    $this->category = Category::factory()->for($this->edition)->create(['max_entries_per_user' => 2]);
    $this->user = User::factory()->create(['country' => 'BD']);
    $this->rules = app(EntryRules::class);
});

it('accepts a complete single-image entry', function () {
    $errors = ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([readyUpload($this->user, $this->category)]), complete: true));

    expect($errors)->toBe([]);
});

it('only accepts entries while the edition accepts submissions', function (EditionPhase $phase, bool $accepted) {
    $this->edition->forceFill(['current_phase' => $phase])->save();

    $errors = ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([])));

    expect(array_key_exists('edition', $errors))->toBe(! $accepted);
})->with([
    'announced' => [EditionPhase::Announced, false],
    'early bird' => [EditionPhase::EarlyBird, true],
    'regular' => [EditionPhase::Regular, true],
    'late' => [EditionPhase::Late, true],
    'closed' => [EditionPhase::Closed, false],
    'judging' => [EditionPhase::Judging, false],
]);

it('rejects categories of another edition and inactive categories', function () {
    $other = Category::factory()->create();
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $other, entryData([]))))->toHaveKey('edition');

    $inactive = Category::factory()->for($this->edition)->inactive()->create();
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $inactive, entryData([]))))->toHaveKey('category');
});

it('requires a verified email and a country', function () {
    $unverified = User::factory()->unverified()->create(['country' => 'BD']);
    $noCountry = User::factory()->create(['country' => null]);

    expect(ruleErrors(fn () => $this->rules->handle($unverified, $this->category, entryData([]))))->toHaveKey('account')
        ->and(ruleErrors(fn () => $this->rules->handle($noCountry, $this->category, entryData([]))))->toHaveKey('account');
});

it('counts entries in the cart and submitted ones against the per-category limit, not drafts', function () {
    Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::InCart)->create();
    Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::Draft)->create();
    Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::Withdrawn)->create();

    $data = entryData([readyUpload($this->user, $this->category)]);
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, $data, complete: true)))->toBe([]);

    Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::Submitted)->create();
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, $data, complete: true)))->toHaveKey('category');

    // Drafts can still be saved at the limit.
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, $data)))->toBe([]);
});

it('does not count the limit twice for an entry already in the cart', function () {
    $this->category->update(['max_entries_per_user' => 1]);
    $entry = Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::InCart)->create();

    $errors = ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([readyUpload($this->user, $this->category)]), $entry, complete: true));

    expect($errors)->toBe([]);
});

it('checks the series image count', function () {
    $series = Category::factory()->for($this->edition)->series(3, 5)->create();
    $uploads = collect(range(1, 6))->map(fn () => readyUpload($this->user, $series))->all();

    $check = fn (int $count, bool $complete) => ruleErrors(fn () => $this->rules->handle($this->user, $series, entryData(array_slice($uploads, 0, $count)), complete: $complete));

    expect($check(2, true))->toHaveKey('images')     // too few for the cart
        ->and($check(2, false))->toBe([])            // fine for a draft
        ->and($check(3, true))->toBe([])
        ->and($check(5, true))->toBe([])
        ->and($check(6, false))->toHaveKey('images'); // too many even for a draft
});

it('requires exactly one image for a single-image entry in the cart', function () {
    [$a, $b] = [readyUpload($this->user, $this->category), readyUpload($this->user, $this->category)];

    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([]), complete: true)))->toHaveKey('images')
        ->and(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([$a, $b]))))->toHaveKey('images');
});

it('only accepts ready uploads', function (UploadStatus $status) {
    $upload = readyUpload($this->user, $this->category, $status);

    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([$upload]))))->toHaveKey('images');
})->with([UploadStatus::Pending, UploadStatus::Uploaded, UploadStatus::Processing, UploadStatus::Rejected, UploadStatus::Failed]);

it('only accepts the user\'s own uploads, and hides that others exist', function () {
    $someoneElse = readyUpload(User::factory()->create(), $this->category);

    $errors = ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([$someoneElse])));

    expect($errors['images'][0])->toBe('One of the images could not be found.');
});

it('only accepts uploads made for this category', function () {
    $otherCategory = Category::factory()->for($this->edition)->create();

    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([readyUpload($this->user, $otherCategory)]))))->toHaveKey('images');
});

it('lets an upload be used in one entry only', function () {
    $upload = readyUpload($this->user, $this->category);
    $first = app(SaveEntry::class)->handle($this->user, $this->category, entryData([$upload]));

    // Saving the same entry again is fine; a second entry with the same upload is not.
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([$upload]), $first)))->toBe([])
        ->and(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([$upload]))))->toHaveKey('images')
        ->and(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, entryData([$upload, $upload]))))->toHaveKey('images');
});

it('only allows AI declarations the category accepts', function () {
    $data = entryData([], ['ai' => AiDeclaration::Generative]);

    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category, $data)))->toHaveKey('ai_declaration');

    $this->category->update(['allows_ai_assisted' => true]);
    expect(ruleErrors(fn () => $this->rules->handle($this->user, $this->category->fresh(), $data)))->toBe([]);
});

it('requires the editing declaration and a series title for the cart', function () {
    $series = Category::factory()->for($this->edition)->series(1, 3)->create();
    $data = entryData([readyUpload($this->user, $series)], ['accepted' => false, 'title' => '']);

    $errors = ruleErrors(fn () => $this->rules->handle($this->user, $series, $data, complete: true));

    expect($errors)->toHaveKeys(['editing_declaration_accepted', 'title'])
        ->and(ruleErrors(fn () => $this->rules->handle($this->user, $series, $data)))->toBe([]);
});
