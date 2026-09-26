<?php

use App\Enums\CategoryType;
use App\Enums\ColorMode;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Prize;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function manager(): User
{
    return User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
}

function categoryPayload(array $overrides = []): array
{
    return [
        'name' => ['en' => 'Street Photography'],
        'description' => ['en' => '<p>Candid moments</p>'],
        'rules' => ['en' => '<p>No staging.</p>'],
        'type' => 'single',
        'max_entries_per_user' => 5,
        'allowed_mimes' => ['image/jpeg'],
        'min_long_edge_px' => 2000,
        'max_long_edge_px' => '',
        'max_file_mb' => 40,
        'color_mode' => 'any',
        'allows_ai_assisted' => '0',
        'is_youth' => '0',
        'is_active' => '1',
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->edition = Edition::factory()->create();
});

it('creates a single-image category and ignores series bounds', function () {
    $this->actingAs(manager())
        ->post(route('admin.editions.categories.store', $this->edition), categoryPayload([
            'series_min_images' => 3,
            'series_max_images' => 5,
        ]))
        ->assertRedirect(route('admin.editions.categories.index', $this->edition))
        ->assertSessionHasNoErrors();

    $category = Category::sole();

    expect($category->edition_id)->toBe($this->edition->id)
        ->and($category->name)->toBe('Street Photography')
        ->and($category->slug)->toBe('street-photography')
        ->and($category->type)->toBe(CategoryType::Single)
        ->and($category->series_min_images)->toBeNull()
        ->and($category->series_max_images)->toBeNull()
        ->and($category->max_long_edge_px)->toBeNull()
        ->and($category->allowed_mimes)->toBe(['image/jpeg']);
});

it('requires min and max images for a series', function () {
    $this->actingAs(manager())
        ->post(route('admin.editions.categories.store', $this->edition), categoryPayload(['type' => 'series']))
        ->assertSessionHasErrors(['series_min_images', 'series_max_images']);

    expect(Category::count())->toBe(0);
});

it('requires the series maximum to be at least the minimum', function () {
    $this->actingAs(manager())
        ->post(route('admin.editions.categories.store', $this->edition), categoryPayload([
            'type' => 'series',
            'series_min_images' => 6,
            'series_max_images' => 4,
        ]))
        ->assertSessionHasErrors('series_max_images');
});

it('creates a valid series category', function () {
    $this->actingAs(manager())
        ->post(route('admin.editions.categories.store', $this->edition), categoryPayload([
            'name' => ['en' => 'Photo Story'],
            'type' => 'series',
            'series_min_images' => 4,
            'series_max_images' => 8,
            'color_mode' => 'monochrome',
        ]))
        ->assertSessionHasNoErrors();

    $category = Category::sole();

    expect($category->type)->toBe(CategoryType::Series)
        ->and($category->series_min_images)->toBe(4)
        ->and($category->series_max_images)->toBe(8)
        ->and($category->color_mode)->toBe(ColorMode::Monochrome)
        ->and($category->uploadRules()->allowsImageCount(4))->toBeTrue();
});

it('validates file rules', function (array $overrides, string $field) {
    $this->actingAs(manager())
        ->post(route('admin.editions.categories.store', $this->edition), categoryPayload($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'no file types' => [['allowed_mimes' => []], 'allowed_mimes'],
    'unknown file type' => [['allowed_mimes' => ['image/gif']], 'allowed_mimes.0'],
    'max edge below min' => [['min_long_edge_px' => 3000, 'max_long_edge_px' => 2000], 'max_long_edge_px'],
    'file too big' => [['max_file_mb' => 500], 'max_file_mb'],
    'name missing' => [['name' => ['en' => '']], 'name.en'],
]);

it('strips scripts from submitted HTML', function () {
    $this->actingAs(manager())
        ->post(route('admin.editions.categories.store', $this->edition), categoryPayload([
            'rules' => ['en' => '<p>Rule</p><script>document.cookie</script><a href="javascript:x()">x</a>'],
        ]));

    $rules = Category::sole()->getTranslation('rules', 'en');

    expect($rules)->toContain('<p>Rule</p>')->not->toContain('script')->not->toContain('javascript:');
});

it('updates a category and keeps its slug', function () {
    $category = Category::factory()->for($this->edition)->create(['name' => ['en' => 'Nature']]);

    $this->actingAs(manager())
        ->put(route('admin.editions.categories.update', [$this->edition, $category]), categoryPayload(['name' => ['en' => 'Wild Nature']]))
        ->assertSessionHasNoErrors();

    $category->refresh();
    expect($category->name)->toBe('Wild Nature')->and($category->slug)->toBe('nature');
});

it('uploads and removes a cover image', function () {
    Storage::fake('public');
    $category = Category::factory()->for($this->edition)->create();

    $this->actingAs(manager())
        ->put(route('admin.editions.categories.update', [$this->edition, $category]), categoryPayload([
            'cover' => UploadedFile::fake()->image('cover.jpg', 1600, 1200),
        ]))
        ->assertSessionHasNoErrors();

    expect($category->fresh()->getFirstMedia(Category::COVER))->not->toBeNull();

    $this->actingAs(manager())
        ->put(route('admin.editions.categories.update', [$this->edition, $category]), categoryPayload(['remove_cover' => '1']));

    expect($category->fresh()->getFirstMedia(Category::COVER))->toBeNull();
});

it('reorders categories of the edition', function () {
    [$a, $b, $c] = Category::factory()->for($this->edition)->count(3)->sequence(
        ['sort_order' => 1], ['sort_order' => 2], ['sort_order' => 3],
    )->create();

    $this->actingAs(manager())
        ->postJson(route('admin.editions.categories.reorder', $this->edition), ['ids' => [$c->id, $a->id, $b->id]])
        ->assertOk();

    expect($this->edition->categories()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);
});

it('refuses to reorder categories of another edition', function () {
    $foreign = Category::factory()->create();

    $this->actingAs(manager())
        ->postJson(route('admin.editions.categories.reorder', $this->edition), ['ids' => [$foreign->id]])
        ->assertUnprocessable();
});

it('scopes categories to their edition', function () {
    $foreign = Category::factory()->create();

    $this->actingAs(manager())
        ->get(route('admin.editions.categories.edit', [$this->edition, $foreign]))
        ->assertNotFound();
});

it('lists categories with their rules summary', function () {
    Category::factory()->for($this->edition)->series(3, 5)->create(['name' => ['en' => 'Documentary']]);

    $this->actingAs(manager())
        ->get(route('admin.editions.categories.index', $this->edition))
        ->assertOk()
        ->assertSee('Documentary')
        ->assertSee('3–5 images');
});

it('lets support view nothing and finance nothing', function (Role $role) {
    $user = User::factory()->withRole($role)->withTwoFactor()->create();

    $this->actingAs($user)->get(route('admin.editions.categories.index', $this->edition))->assertForbidden();
    $this->actingAs($user)->post(route('admin.editions.categories.store', $this->edition), categoryPayload())->assertForbidden();
})->with([Role::Support, Role::Finance]);

it('deletes a category with its prizes', function () {
    $category = Category::factory()->for($this->edition)->create();
    Prize::factory()->for($this->edition)->create(['category_id' => $category->id]);

    $this->actingAs(manager())->delete(route('admin.editions.categories.destroy', [$this->edition, $category]))->assertRedirect();

    expect(Category::count())->toBe(0)->and($this->edition->prizes()->count())->toBe(0);
});
