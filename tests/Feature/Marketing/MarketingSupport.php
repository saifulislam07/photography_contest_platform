<?php

require_once __DIR__.'/../Operations/OperationsTestSupport.php';
require_once __DIR__.'/../Gallery/GallerySupport.php';

use App\Enums\EntryStatus;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Services\Marketing\IdentityHashes;
use Illuminate\Support\Str;

/*
 * Helpers for the Phase 24 tests (loaded with require_once).
 */

/**
 * The active edition and the one before it, one category each.
 *
 * @return array{current: Edition, previous: Edition, street: Category, nature: Category, oldStreet: Category}
 */
function marketingEditions(): array
{
    $previous = Edition::factory()->create(['year' => 2026, 'name' => 'Photo Awards 2026']);
    $current = Edition::factory()->active()->create(['year' => 2027, 'name' => 'Photo Awards 2027']);

    return [
        'current' => $current,
        'previous' => $previous,
        'street' => Category::factory()->for($current)->create(['name' => 'Street', 'slug' => 'street']),
        'nature' => Category::factory()->for($current)->create(['name' => 'Nature', 'slug' => 'nature']),
        'oldStreet' => Category::factory()->for($previous)->create(['name' => 'Street', 'slug' => 'street-2026']),
    ];
}

/**
 * A verified photographer account; `marketing` is their email preference.
 *
 * @param  array<string, mixed>  $attributes
 */
function photographer(string $email, bool $marketing = true, array $attributes = []): User
{
    return User::factory()->create([
        'email' => $email,
        'name' => ucfirst(strtok($email, '@') ?: 'Someone').' Example',
        'email_verified_at' => now(),
        'notification_preferences' => ['marketing' => $marketing],
        ...$attributes,
    ]);
}

function submittedEntry(User $user, Category $category, EntryStatus $status = EntryStatus::Submitted): Entry
{
    return Entry::factory()->for($user)->for($category)->status($status)->create();
}

/**
 * A newsletter subscriber (confirmed unless told otherwise).
 */
function subscriber(string $email, bool $confirmed = true, bool $unsubscribed = false): NewsletterSubscriber
{
    return NewsletterSubscriber::query()->forceCreate([
        'email' => $email, 'locale' => 'en', 'token' => Str::random(40), 'source' => 'test',
        'confirmed_at' => $confirmed ? now() : null, 'unsubscribed_at' => $unsubscribed ? now() : null,
    ]);
}

function ipHash(string $ip): string
{
    return (string) app(IdentityHashes::class)->ip($ip);
}
