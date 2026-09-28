<?php

require_once __DIR__.'/EntryTestSupport.php';

use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\Entry;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Models\User;
use App\Services\Entries\EntryCodeGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");

    $this->edition = rulesEdition(EditionPhase::Regular);
    $this->category = Category::factory()->for($this->edition)->create();
    $this->series = Category::factory()->for($this->edition)->series(2, 4)->create();
    $this->user = User::factory()->create(['country' => 'BD']);
});

function imagePayload(Upload ...$uploads): array
{
    return array_map(fn (Upload $upload) => ['upload_id' => $upload->id, 'title' => 'Image '.$upload->id], $uploads);
}

it('renders the stepper with categories, rules and remaining allowance', function () {
    $this->actingAs($this->user)->get(route('account.entries.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Entries/Form')
            ->has('categories', 2)
            ->where('categories.0.remaining', 10)
            ->where('blockers', []));
});

it('creates a draft with an anonymous code and attaches the uploads', function () {
    $upload = readyUpload($this->user, $this->category);

    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->category->id,
        'title' => 'Morning market',
        'ai_declaration' => 'none',
        'images' => imagePayload($upload),
    ])->assertRedirect(route('account.entries.index'));

    $entry = Entry::sole();

    expect($entry->status)->toBe(EntryStatus::Draft)
        ->and($entry->code)->toMatch('/^E'.substr((string) $this->edition->year, -2).'-['.EntryCodeGenerator::ALPHABET.']{6}$/')
        ->and($entry->images)->toHaveCount(1)
        ->and($upload->fresh()->attached_at)->not->toBeNull();
});

it('saves and adds to the cart in one go', function () {
    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->category->id,
        'ai_declaration' => 'none',
        'editing_declaration_accepted' => true,
        'images' => imagePayload(readyUpload($this->user, $this->category)),
        'add_to_cart' => true,
    ])->assertRedirect(route('account.cart'));

    expect(Entry::sole()->status)->toBe(EntryStatus::InCart);
});

it('keeps the draft and explains why it cannot go into the cart yet', function () {
    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->series->id,
        'title' => 'Tide',
        'ai_declaration' => 'none',
        'editing_declaration_accepted' => true,
        'images' => imagePayload(readyUpload($this->user, $this->series)), // needs 2
        'add_to_cart' => true,
    ])->assertSessionHasErrors('images');

    expect(Entry::sole()->status)->toBe(EntryStatus::Draft);
});

it('persists a new series order', function () {
    $uploads = [readyUpload($this->user, $this->series), readyUpload($this->user, $this->series), readyUpload($this->user, $this->series)];

    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->series->id, 'title' => 'Tide', 'ai_declaration' => 'none', 'images' => imagePayload(...$uploads),
    ]);
    $entry = Entry::sole();

    $this->put(route('account.entries.update', $entry), [
        'title' => 'Tide', 'ai_declaration' => 'none', 'images' => imagePayload($uploads[2], $uploads[0], $uploads[1]),
    ])->assertSessionHasNoErrors();

    expect($entry->fresh()->images->pluck('upload_id')->all())->toBe([$uploads[2]->id, $uploads[0]->id, $uploads[1]->id])
        ->and($entry->fresh()->images->pluck('position')->all())->toBe([1, 2, 3]);
});

it('releases uploads that are removed from an entry', function () {
    [$a, $b] = [readyUpload($this->user, $this->series), readyUpload($this->user, $this->series)];
    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->series->id, 'ai_declaration' => 'none', 'images' => imagePayload($a, $b),
    ]);

    $this->put(route('account.entries.update', Entry::sole()), ['ai_declaration' => 'none', 'images' => imagePayload($a)]);

    expect($b->fresh()->attached_at)->toBeNull()->and($a->fresh()->attached_at)->not->toBeNull();
});

it('hides other users\' entries', function () {
    $entry = Entry::factory()->for($this->category)->create();

    $this->actingAs($this->user)->get(route('account.entries.edit', $entry))->assertNotFound();
    $this->put(route('account.entries.update', $entry), ['ai_declaration' => 'none'])->assertNotFound();
    $this->delete(route('account.entries.destroy', $entry))->assertNotFound();
    $this->post(route('account.cart.add', $entry))->assertNotFound();
});

it('deletes drafts only, and frees their uploads', function () {
    $upload = readyUpload($this->user, $this->category);
    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->category->id, 'ai_declaration' => 'none', 'images' => imagePayload($upload),
    ]);
    $entry = Entry::sole();

    $this->delete(route('account.entries.destroy', $entry))->assertRedirect(route('account.entries.index'));

    expect(Entry::count())->toBe(0)
        ->and(Entry::withTrashed()->count())->toBe(1)
        ->and($upload->fresh()->attached_at)->toBeNull();

    // The freed upload can be used again.
    $this->post(route('account.entries.store'), [
        'category_id' => $this->category->id, 'ai_declaration' => 'none', 'images' => imagePayload($upload),
    ])->assertSessionHasNoErrors();

    $inCart = Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::InCart)->create();
    $this->delete(route('account.entries.destroy', $inCart))->assertSessionHasErrors('entry');
});

it('lists my entries with thumbnails and the own-duplicate flag', function () {
    $upload = readyUpload($this->user, $this->category);
    $other = readyUpload($this->user, $this->category);
    $upload->forceFill(['status' => UploadStatus::Ready])->save();
    UploadDuplicate::create(['upload_id' => $other->id, 'matched_upload_id' => $upload->id, 'distance' => 2, 'exact' => false, 'same_user' => true]);

    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->category->id, 'ai_declaration' => 'none', 'images' => imagePayload($upload),
    ]);

    $this->get(route('account.entries.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Entries/Index')
            ->has('entries', 1)
            ->where('entries.0.status', 'draft')
            ->where('entries.0.duplicateOfOwn', true)
            ->where('entries.0.thumbUrl', "https://signed.test/thumbs/{$upload->id}.jpg"));
});

it('offers only unused, ready uploads of the category in the picker', function () {
    $free = readyUpload($this->user, $this->category);
    $used = readyUpload($this->user, $this->category);
    readyUpload($this->user, $this->category, UploadStatus::Processing);
    readyUpload($this->user, $this->series);
    Entry::factory()->for($this->user)->for($this->category)->create()->images()->create(['upload_id' => $used->id, 'position' => 1]);

    $this->actingAs($this->user)->getJson(route('account.entries.available', $this->category))
        ->assertOk()
        ->assertJsonCount(1, 'uploads')
        ->assertJsonPath('uploads.0.id', $free->id);
});

it('lets submitted entries change metadata only when the edition allows it', function () {
    [$a, $b] = [readyUpload($this->user, $this->series), readyUpload($this->user, $this->series)];
    $this->actingAs($this->user)->post(route('account.entries.store'), [
        'category_id' => $this->series->id, 'title' => 'Old', 'ai_declaration' => 'none', 'images' => imagePayload($a, $b),
    ]);
    $entry = Entry::sole();
    $entry->forceFill(['status' => EntryStatus::Submitted])->save();

    $this->put(route('account.entries.update', $entry), ['title' => 'New', 'ai_declaration' => 'none', 'images' => imagePayload($a, $b)])
        ->assertSessionHasErrors('entry');

    $this->edition->update(['settings' => ['entries_editable_after_submission' => true]]);

    $this->put(route('account.entries.update', $entry), ['title' => 'New', 'ai_declaration' => 'none', 'images' => imagePayload($b, $a)])
        ->assertSessionHasErrors('images');

    $this->put(route('account.entries.update', $entry), ['title' => 'New', 'ai_declaration' => 'none', 'images' => imagePayload($a, $b)])
        ->assertSessionHasNoErrors();

    expect($entry->fresh()->title)->toBe('New');
});

it('generates unique codes', function () {
    $generator = app(EntryCodeGenerator::class);
    $codes = collect(range(1, 500))->map(fn () => $generator->generate($this->edition));

    expect($codes->unique())->toHaveCount(500)
        ->and($codes->every(fn (string $code) => ! preg_match('/[01IO]/', substr($code, 4))))->toBeTrue();
});

it('never reuses a code, even of a deleted entry', function () {
    $entry = Entry::factory()->for($this->category)->create(['code' => 'E'.substr((string) $this->edition->year, -2).'-AAAAAA']);
    $entry->delete();

    expect(fn () => Entry::factory()->for($this->category)->create(['code' => $entry->code]))
        ->toThrow(UniqueConstraintViolationException::class);
});
