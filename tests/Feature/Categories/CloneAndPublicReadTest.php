<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\CloneEdition;
use App\Enums\CategoryType;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Prize;
use App\Services\PublicCategories;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('copies categories and prizes when cloning an edition', function () {
    Storage::fake('public');
    $source = Edition::factory()->create(['year' => 2026, 'name' => 'Awards 2026']);

    $street = Category::factory()->for($source)->create([
        'name' => ['en' => 'Street', 'bn' => 'রাস্তা'],
        'sort_order' => 2,
        'max_file_mb' => 33,
    ]);
    $street->addMedia(UploadedFile::fake()->image('street.jpg', 800, 600))->toMediaCollection(Category::COVER);
    $story = Category::factory()->for($source)->series(4, 8)->create(['name' => ['en' => 'Story'], 'sort_order' => 1]);

    Prize::factory()->for($source)->create(['category_id' => null, 'title' => ['en' => 'Grand'], 'cash_amount' => 500_000]);
    Prize::factory()->for($source)->create(['category_id' => $street->id, 'title' => ['en' => 'Street Winner'], 'rank' => 1]);
    Prize::factory()->for($source)->create(['category_id' => $story->id, 'title' => ['en' => 'Story Winner'], 'rank' => 1]);

    $clone = app(CloneEdition::class)->handle($source);

    $clonedCategories = $clone->categories()->get();

    expect($clonedCategories->pluck('slug')->all())->toBe(['story', 'street'])
        ->and($clonedCategories->pluck('id')->intersect([$street->id, $story->id]))->toBeEmpty();

    $clonedStreet = $clonedCategories->firstWhere('slug', 'street');
    $clonedStory = $clonedCategories->firstWhere('slug', 'story');

    expect($clonedStreet->getTranslation('name', 'bn'))->toBe('রাস্তা')
        ->and($clonedStreet->max_file_mb)->toBe(33)
        ->and($clonedStreet->getFirstMedia(Category::COVER))->not->toBeNull()
        ->and($clonedStory->type)->toBe(CategoryType::Series)
        ->and($clonedStory->series_max_images)->toBe(8);

    $prizes = $clone->prizes()->get();

    expect($prizes)->toHaveCount(3)
        ->and($prizes->firstWhere('title', 'Grand')->category_id)->toBeNull()
        ->and($prizes->firstWhere('title', 'Grand')->cash_amount)->toBe(500_000)
        ->and($prizes->firstWhere('title', 'Street Winner')->category_id)->toBe($clonedStreet->id)
        ->and($prizes->firstWhere('title', 'Story Winner')->category_id)->toBe($clonedStory->id);

    // The source keeps its own records.
    expect($source->categories()->count())->toBe(2)->and($source->prizes()->count())->toBe(3);
});

it('returns only active categories of the current edition, in order, with prizes by rank', function () {
    $current = Edition::factory()->create();
    $other = Edition::factory()->create();

    $b = Category::factory()->for($current)->create(['name' => ['en' => 'B'], 'sort_order' => 2]);
    $a = Category::factory()->for($current)->create(['name' => ['en' => 'A'], 'sort_order' => 1]);
    Category::factory()->for($current)->inactive()->create(['name' => ['en' => 'Hidden']]);
    Category::factory()->for($other)->create(['name' => ['en' => 'Other edition']]);

    Prize::factory()->for($current)->create(['category_id' => $a->id, 'title' => ['en' => 'Second'], 'rank' => 2]);
    Prize::factory()->for($current)->create(['category_id' => $a->id, 'title' => ['en' => 'First'], 'rank' => 1]);
    Prize::factory()->for($current)->create(['category_id' => null, 'title' => ['en' => 'Grand'], 'rank' => 1]);

    app(ActivateEdition::class)->handle($current);

    $service = app(PublicCategories::class);
    $categories = $service->categories();

    expect($categories->pluck('name')->all())->toBe(['A', 'B'])
        ->and($categories->first()->relationLoaded('prizes'))->toBeTrue()
        ->and($categories->first()->prizes->pluck('title')->all())->toBe(['First', 'Second'])
        ->and($service->overallPrizes()->pluck('title')->all())->toBe(['Grand'])
        ->and($service->findBySlug($b->slug)?->id)->toBe($b->id)
        ->and($service->findBySlug('hidden'))->toBeNull();
});

it('returns nothing when no edition is active', function () {
    Category::factory()->create();

    expect(app(PublicCategories::class)->categories())->toBeEmpty()
        ->and(app(PublicCategories::class)->overallPrizes())->toBeEmpty();
});

it('builds upload rules from a category', function () {
    $category = Category::factory()->series(3, 5)->create([
        'allowed_mimes' => ['image/jpeg', 'image/png'],
        'min_long_edge_px' => 2400,
        'max_file_mb' => 25,
    ]);

    $rules = $category->uploadRules();

    expect($rules->allowsMime('image/png'))->toBeTrue()
        ->and($rules->minLongEdgePx)->toBe(2400)
        ->and($rules->maxFileBytes())->toBe(25 * 1024 * 1024)
        ->and($rules->minImages())->toBe(3)
        ->and($rules->maxImages())->toBe(5);
});

it('keeps slugs unique per edition but allows the same slug in another edition', function () {
    $edition = Edition::factory()->create();
    $first = Category::factory()->for($edition)->create(['name' => ['en' => 'Nature']]);
    $second = Category::factory()->for($edition)->create(['name' => ['en' => 'Nature']]);
    $elsewhere = Category::factory()->create(['name' => ['en' => 'Nature']]);

    expect($first->slug)->toBe('nature')
        ->and($second->slug)->toBe('nature-1')
        ->and($elsewhere->slug)->toBe('nature');
});
