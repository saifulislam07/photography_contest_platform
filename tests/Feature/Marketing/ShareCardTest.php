<?php

require_once __DIR__.'/../Gallery/GallerySupport.php';

use App\Enums\EntryStatus;
use App\Enums\ShareCardType;
use App\Events\ResultsPublished;
use App\Jobs\GenerateShareCards;
use App\Models\ShareCard;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Phase 24: share cards — and the results embargo.
 */

beforeEach(fn () => fakeGalleryDisks());

function cardTypes($entry): array
{
    return ShareCard::query()->where('entry_id', $entry->id)->get()->map(fn (ShareCard $c) => $c->type->value.':'.$c->format)->sort()->values()->all();
}

it('makes only the “I entered” cards while the results are embargoed', function () {
    $g = galleryEdition(published: false); // the winner, finalists… are judged but not announced

    GenerateShareCards::dispatchSync($g['winner']);
    GenerateShareCards::dispatchSync($g['finalist']);

    expect(cardTypes($g['winner']))->toBe(['entered:landscape', 'entered:square'])
        ->and(cardTypes($g['finalist']))->toBe(['entered:landscape', 'entered:square'])
        ->and(ShareCard::query()->whereIn('type', [ShareCardType::Shortlisted, ShareCardType::Winner])->exists())->toBeFalse();

    // The account page offers no result card either.
    $this->actingAs($g['winner']->user)->get(route('account.share-cards'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('User/ShareCards')
        ->where('entries.0.cards', fn ($cards) => collect($cards)->every(fn ($c) => $c['type'] === 'entered')));
});

it('adds the result cards when the results are published, in both sizes', function () {
    $g = galleryEdition(published: false);
    GenerateShareCards::dispatchSync($g['winner']);

    $g['edition']->forceFill(['results_published_at' => now()])->save();
    ResultsPublished::dispatch($g['edition']); // queue is sync in tests

    expect(cardTypes($g['winner']))->toBe(['entered:landscape', 'entered:square', 'winner:landscape', 'winner:square'])
        ->and(cardTypes($g['finalist']))->toContain('shortlisted:square')
        ->and(cardTypes($g['notSelected']))->toBe([]); // no result card below the shortlist

    $square = ShareCard::query()->where(['entry_id' => $g['winner']->id, 'type' => 'winner', 'format' => 'square'])->sole();
    $landscape = ShareCard::query()->where(['entry_id' => $g['winner']->id, 'type' => 'winner', 'format' => 'landscape'])->sole();
    expect(getimagesizefromstring(Storage::disk('public')->get($square->path))[0])->toBe(1080)
        ->and(array_slice(getimagesizefromstring(Storage::disk('public')->get($landscape->path)), 0, 2))->toBe([1200, 630]);

    $this->actingAs($g['winner']->user)->get(route('account.share-cards.download', $square))->assertOk()->assertDownload();
    $this->actingAs($g['mention']->user)->get(route('account.share-cards.download', $square))->assertNotFound();
});

it('removes the cards of an entry that leaves the running', function () {
    $g = galleryEdition();
    GenerateShareCards::dispatchSync($g['finalist']);
    $paths = ShareCard::query()->where('entry_id', $g['finalist']->id)->pluck('path');
    expect($paths)->toHaveCount(4);

    $g['finalist']->forceFill(['status' => EntryStatus::Disqualified])->save(); // the model hook queues a refresh

    expect(ShareCard::query()->where('entry_id', $g['finalist']->id)->count())->toBe(0);
    $paths->each(fn (string $path) => Storage::disk('public')->assertMissing($path));
});
