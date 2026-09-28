<?php

use App\Actions\Editions\ActivateEdition;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\PricingModel;
use App\Enums\UploadStatus;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\FeeTier;
use App\Models\Upload;
use App\Models\User;
use App\Services\Entries\CartService;
use Illuminate\Support\Facades\Storage;

/**
 * Shared setup for the payment tests: an edition in early bird (year 2027),
 * USD 20 / BDT 1,000 per entry, and a photographer with complete entries in the cart.
 */
function paymentEdition(): Edition
{
    // Cart pages sign thumbnail URLs.
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");

    $edition = Edition::factory()->withWindows([
        'early_bird' => now()->subDays(5)->toDateTimeString(),
        'regular' => now()->addDays(20)->toDateTimeString(),
        'closed' => now()->addDays(60)->toDateTimeString(),
    ])->create(['year' => 2027]);
    app(ActivateEdition::class)->handle($edition);
    $edition->forceFill(['current_phase' => EditionPhase::EarlyBird])->save();

    foreach ([EditionPhase::EarlyBird, EditionPhase::Regular] as $phase) {
        FeeTier::factory()->for($edition)->phase($phase)
            ->model(PricingModel::PerEntry, ['USD' => ['first_entry' => 2000], 'BDT' => ['first_entry' => 100000]])->create();
    }

    return $edition;
}

/**
 * @return array{0: User, 1: Cart, 2: list<Entry>}
 */
function cartWithEntries(Edition $edition, int $count = 2, string $country = 'BD'): array
{
    $user = User::factory()->create(['country' => $country]);
    $category = Category::query()->where('edition_id', $edition->id)->first() ?? Category::factory()->for($edition)->create();
    $cart = app(CartService::class)->openOrCreate($user, $edition->id);
    $entries = [];

    for ($i = 0; $i < $count; $i++) {
        $entry = Entry::factory()->for($user)->for($category)->status(EntryStatus::InCart)->create(['editing_declaration_accepted' => true]);
        $upload = Upload::factory()->for($user)->status(UploadStatus::Ready)->create(['edition_id' => $edition->id, 'category_id' => $category->id]);
        $entry->images()->create(['upload_id' => $upload->id, 'position' => 1]);
        $cart->items()->create(['entry_id' => $entry->id]);
        $entries[] = $entry;
    }

    return [$user, $cart, $entries];
}
