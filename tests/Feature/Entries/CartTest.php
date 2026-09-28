<?php

require_once __DIR__.'/EntryTestSupport.php';

use App\Actions\Entries\AddEntryToCart;
use App\Enums\CartStatus;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Entry;
use App\Models\User;
use App\Services\Entries\CartService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");

    $this->edition = rulesEdition(EditionPhase::EarlyBird);
    $this->category = Category::factory()->for($this->edition)->create(['max_entries_per_user' => 5]);
    $this->user = User::factory()->create(['country' => 'US']);
});

function completeDraft(User $user, Category $category): Entry
{
    $entry = Entry::factory()->for($user)->for($category)->create(['editing_declaration_accepted' => true]);
    $entry->images()->create(['upload_id' => readyUpload($user, $category)->id, 'position' => 1]);

    return $entry;
}

it('adds a complete draft to the one open cart and back', function () {
    $entry = completeDraft($this->user, $this->category);

    $this->actingAs($this->user)->post(route('account.cart.add', $entry))->assertSessionHasNoErrors();

    $cart = Cart::sole();
    expect($entry->fresh()->status)->toBe(EntryStatus::InCart)
        ->and($cart->status)->toBe(CartStatus::Open)
        ->and($cart->items()->pluck('entry_id')->all())->toBe([$entry->id]);

    // Adding twice is harmless.
    $this->post(route('account.cart.add', $entry));
    expect($cart->items()->count())->toBe(1);

    $this->delete(route('account.cart.remove', $entry))->assertSessionHasNoErrors();

    expect($entry->fresh()->status)->toBe(EntryStatus::Draft)
        ->and($cart->items()->count())->toBe(0);
});

it('keeps one open cart per user and edition', function () {
    $second = completeDraft($this->user, $this->category);
    $this->actingAs($this->user)->post(route('account.cart.add', completeDraft($this->user, $this->category)));
    $this->post(route('account.cart.add', $second));

    expect(Cart::count())->toBe(1)->and(Cart::sole()->items()->count())->toBe(2);

    // A closed cart makes room for a new open one.
    Cart::sole()->close(CartStatus::CheckedOut);
    $service = app(CartService::class);
    $new = $service->openOrCreate($this->user, $this->edition->id);

    expect(Cart::count())->toBe(2)
        ->and($new->status)->toBe(CartStatus::Open)
        ->and($service->openOrCreate($this->user, $this->edition->id)->id)->toBe($new->id);
});

it('refuses incomplete drafts and the limit, with reasons', function () {
    $incomplete = Entry::factory()->for($this->user)->for($this->category)->create(['editing_declaration_accepted' => false]);

    $this->actingAs($this->user)->post(route('account.cart.add', $incomplete))
        ->assertSessionHasErrors(['images', 'editing_declaration_accepted']);

    $this->category->update(['max_entries_per_user' => 1]);
    $this->post(route('account.cart.add', completeDraft($this->user, $this->category)))->assertSessionHasNoErrors();
    $this->post(route('account.cart.add', completeDraft($this->user, $this->category)))->assertSessionHasErrors('category');

    expect(Entry::status(EntryStatus::InCart)->count())->toBe(1);
});

it('only moves drafts into the cart', function () {
    $submitted = completeDraft($this->user, $this->category);
    $submitted->forceFill(['status' => EntryStatus::Submitted])->save();

    expect(fn () => app(AddEntryToCart::class)->handle($this->user, $submitted))
        ->toThrow(ValidationException::class);
});

it('summarises the cart per category for pricing', function () {
    $series = Category::factory()->for($this->edition)->series(1, 3)->create(['name' => ['en' => 'Aerial']]);
    $this->actingAs($this->user);
    $this->post(route('account.cart.add', completeDraft($this->user, $this->category)));
    $this->post(route('account.cart.add', completeDraft($this->user, $this->category)));
    $this->post(route('account.cart.add', completeDraft($this->user, $series)));

    $summary = app(CartService::class)->summary(app(CartService::class)->open($this->user, $this->edition->id));

    expect($summary->totalEntries())->toBe(3)
        ->and(collect($summary->categories)->pluck('count', 'categoryId')->all())->toBe([$series->id => 1, $this->category->id => 2]);

    $this->get(route('account.cart'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Cart')
            ->has('entries', 3)
            ->where('summary.totalEntries', 3)
            ->where('checkoutEnabled', false));
});

it('counts entries on the dashboard', function () {
    completeDraft($this->user, $this->category);
    $this->actingAs($this->user)->post(route('account.cart.add', completeDraft($this->user, $this->category)));
    Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::Submitted)->create();

    $this->get(route('account.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('entryCounts', ['draft' => 1, 'unpaid' => 1, 'submitted' => 1]));
});
