<?php

require_once __DIR__.'/GallerySupport.php';
require_once __DIR__.'/../Operations/OperationsTestSupport.php';

use App\Enums\EditionPhase;
use App\Enums\Role;
use App\Jobs\BuildShowcase;
use App\Models\Edition;
use App\Services\Gallery\ShowcaseImages;
use App\Services\Uploads\UploadFiles;
use App\Settings\GallerySettings;
use App\Settings\WatermarkSettings;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\TestImages;

/*
 * Phase 21: the public winners gallery, archive, entry pages and share images.
 */

beforeEach(fn () => fakeGalleryDisks());

function codes(array $cards): array
{
    return collect($cards)->pluck('code')->sort()->values()->all();
}

it('keeps embargoed results out of every gallery page', function () {
    $g = galleryEdition(2026, published: false);

    $this->get('/winners/2026')->assertNotFound();
    $this->get('/winners/2026/street')->assertNotFound();
    $this->get('/winners/2026/entry/'.$g['winner']->code)->assertNotFound();
    $this->get('/og/winners/2026/'.$g['winner']->code.'.jpg')->assertNotFound();

    $this->get('/winners')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Winners/Edition')->where('showcase', null));
    $this->get('/archive')->assertInertia(fn (Assert $page) => $page->where('editions', []));
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('galleryPublished', false));
});

it('shows award winners and finalists of a published edition, never the rest', function () {
    $g = galleryEdition();

    $this->get('/winners')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Winners/Edition')
        ->where('showcase.edition.year', 2026)
        ->where('showcase.edition.winnersCount', 2)
        ->where('showcase.overall.0.code', $g['winner']->code)
        ->where('showcase.overall.0.award.title', 'Photographer of the Year')
        ->where('showcase.categories.0.slug', 'street')
        ->where('showcase.categories.0.entries', fn ($entries) => codes($entries->all()) === collect([$g['winner'], $g['mention'], $g['finalist']])->pluck('code')->sort()->values()->all())
        ->where('showcase.categories.0.entries.0.code', $g['winner']->code)
        ->where('showcase.categories.0.entries.1.code', $g['mention']->code));

    $this->get('/winners/2026/street')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Winners/Category')
        ->has('entries', 3)
        ->where('entries.2.code', $g['finalist']->code)
        ->where('entries.2.award', null));

    $this->get('/winners/2026/entry/'.$g['notSelected']->code)->assertNotFound();
    $this->get('/winners/2026/entry/'.$g['disqualified']->code)->assertNotFound();
    $this->get('/winners/2026/nonexistent')->assertNotFound();
});

it('shows an entry with its awards, citations and neighbours', function () {
    $g = galleryEdition();

    $this->get('/winners/2026/entry/'.$g['mention']->code)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Winners/Entry')
        ->where('entry.title', 'Rickshaw Rain')
        ->where('entry.awards.0.citation', 'Quiet and true.')
        ->where('entry.photographer.name', 'Rickshaw Rain Photographer')
        ->where('entry.photographer.country', 'Bangladesh')
        ->where('previous.code', $g['winner']->code)
        ->where('next.code', $g['finalist']->code)
        ->where('entry.ogImage', route('og.winner', [2026, $g['mention']->code])));

    // The overall prize comes first on the winner's page.
    $this->get('/winners/2026/entry/'.$g['winner']->code)->assertInertia(fn (Assert $page) => $page
        ->where('entry.awards.0.title', 'Photographer of the Year')
        ->where('entry.awards.1.title', 'Street — First Prize'));

    // Another edition's entry is not reachable under this year.
    $other = galleryEdition(2025);
    $this->get('/winners/2026/entry/'.$other['winner']->code)->assertNotFound();
});

it('names photographers only when their profile allows it', function () {
    $g = galleryEdition();
    $user = $g['mention']->user;
    $user->profileOrCreate()->forceFill(['display_name' => 'R. Rain', 'bio' => 'Shoots monsoons.'])->save();

    $this->get('/winners/2026/entry/'.$g['mention']->code)->assertInertia(fn (Assert $page) => $page
        ->where('entry.photographer.name', 'R. Rain')
        ->where('entry.photographer.bio', 'Shoots monsoons.'));

    // The photographer turns public display off in their profile: hidden at once (cache flushed).
    $this->actingAs($user)->post(route('account.profile.update'), [
        'country' => 'BD', 'display_name' => 'R. Rain', 'bio' => 'Shoots monsoons.', 'show_in_gallery' => '0',
    ])->assertSessionHasNoErrors();
    auth()->logout();

    expect($user->profile->fresh()->show_in_gallery)->toBeFalse()
        ->and(Activity::query()->where('event', 'gallery_display_changed')->exists())->toBeTrue();

    $response = $this->get('/winners/2026/entry/'.$g['mention']->code);
    $response->assertInertia(fn (Assert $page) => $page->where('entry.photographer', null));
    expect($response->getContent())->not->toContain('R. Rain')->not->toContain('Shoots monsoons')->not->toContain($user->name);

    $this->get('/winners/2026')->assertInertia(fn (Assert $page) => $page->where('showcase.categories.0.entries.1.photographer', null));
});

it('never names a deleted (anonymised) photographer', function () {
    $g = galleryEdition();
    $g['finalist']->user->forceFill(['name' => 'Deleted user', 'anonymized_at' => now()])->save();

    $this->get('/winners/2026/entry/'.$g['finalist']->code)->assertInertia(fn (Assert $page) => $page->where('entry.photographer', null));
});

it('can leave out finalists without an award', function () {
    galleryEdition();
    app(GallerySettings::class)->fill(['show_finalists' => false])->save();

    $this->get('/winners/2026/street')->assertInertia(fn (Assert $page) => $page->has('entries', 2));
});

it('lists every published edition in the archive with its numbers', function () {
    galleryEdition(2025);
    galleryEdition(2026);
    galleryEdition(2027, published: false);

    $this->get('/archive')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Winners/Archive')
        ->has('editions', 2)
        ->where('editions.0.year', 2026)
        ->where('editions.0.winnersCount', 2)
        ->where('editions.0.finalistsCount', 3)
        ->where('editions.1.year', 2025));

    $this->get('/winners/2026')->assertInertia(fn (Assert $page) => $page->has('archive', 2));
});

it('shows the latest winners on the home page while entries are open', function () {
    $g = galleryEdition(2026);
    $current = Edition::factory()->create(['year' => 2027]);
    $current->phaseWindows()->create(['phase' => EditionPhase::EarlyBird, 'starts_at' => now()->subDay()]);
    $current->forceFill(['current_phase' => EditionPhase::EarlyBird, 'is_active' => true])->save();

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('galleryPublished', true)
        ->where('sections', fn ($sections) => in_array('winners', $sections->all(), true))
        ->where('winners.edition.year', 2026)
        ->where('winners.entries.0.code', $g['winner']->code));
});

it('builds gallery images: winners without the watermark, finalists with it, press files for winners', function () {
    $g = galleryEdition();
    Storage::disk('public')->put('watermark/mark.png', TestImages::watermarkPng(200));
    $watermark = app(WatermarkSettings::class);
    $watermark->image = 'watermark/mark.png';
    $watermark->save();

    BuildShowcase::dispatchSync($g['edition']);

    $winnerUpload = $g['winner']->images()->first()->upload->fresh();
    $finalistUpload = $g['finalist']->images()->first()->upload->fresh();

    expect($winnerUpload->meta['showcase'])->toMatchArray(['watermarked' => false, 'press' => true])
        ->and($winnerUpload->meta['showcase']['widths'])->toBe([640, 960])  // the 1200 px preview is never upscaled
        ->and($finalistUpload->meta['showcase'])->toMatchArray(['watermarked' => true, 'press' => false]);

    Storage::disk(UploadFiles::diskFor('public'))->assertExists(ShowcaseImages::key($winnerUpload->id, 640));
    Storage::disk(UploadFiles::diskFor('preview'))->assertExists(ShowcaseImages::pressKey($winnerUpload->id));
    Storage::disk(UploadFiles::diskFor('preview'))->assertMissing(ShowcaseImages::pressKey($finalistUpload->id));

    // The not-selected entry gets nothing public.
    Storage::disk(UploadFiles::diskFor('public'))->assertMissing(ShowcaseImages::key($g['notSelected']->images()->first()->upload_id, 640));

    $this->get('/winners/2026/entry/'.$g['winner']->code)->assertInertia(fn (Assert $page) => $page
        ->where('entry.images.0.photo.srcset', fn ($srcset) => str_contains($srcset, "showcase/{$winnerUpload->id}/640.webp 640w")));

    // Unpublished editions are never built.
    $hidden = galleryEdition(2027, published: false);
    BuildShowcase::dispatchSync($hidden['edition']);
    expect($hidden['winner']->images()->first()->upload->fresh()->meta['showcase'] ?? null)->toBeNull();
});

it('rebuilds the gallery images when the gallery settings change what is watermarked', function () {
    galleryEdition();
    Queue::fake();
    $admin = opsStaff(Role::SuperAdmin);

    $this->actingAs($admin)->get(route('admin.settings.gallery'))->assertOk()->assertSee('Winners gallery');

    $this->actingAs($admin)->put(route('admin.settings.gallery.update'), ['winners_unwatermarked' => '1', 'show_finalists' => '1', 'press_access_days' => 14, 'press_link_minutes' => 30])
        ->assertSessionHasNoErrors();
    Queue::assertNothingPushed(); // nothing that changes the images

    $this->actingAs($admin)->put(route('admin.settings.gallery.update'), ['winners_unwatermarked' => '0', 'show_finalists' => '1', 'press_access_days' => 14, 'press_link_minutes' => 30]);
    Queue::assertPushed(BuildShowcase::class, 1);
    expect(app(GallerySettings::class)->press_access_days)->toBe(14);
});

it('renders and caches a 1200 × 630 share image', function () {
    $g = galleryEdition();

    $response = $this->get('/og/winners/2026/'.$g['winner']->code.'.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    [$width, $height] = getimagesizefromstring($response->getContent());

    expect([$width, $height])->toBe([1200, 630])
        ->and(Storage::disk('public')->allFiles('og/winners/2026'))->toHaveCount(1);

    $this->get('/og/winners/2026/'.$g['winner']->code.'.jpg')->assertOk();
    expect(Storage::disk('public')->allFiles('og/winners/2026'))->toHaveCount(1);

    $this->get('/og/winners/2026/'.$g['notSelected']->code.'.jpg')->assertNotFound();
});

it('lists gallery pages in the sitemap', function () {
    $g = galleryEdition();
    galleryEdition(2027, published: false);
    $path = storage_path('framework/testing/sitemap.xml');

    $this->artisan('sitemap:generate', ['--path' => $path])->assertSuccessful();
    $xml = (string) file_get_contents($path);

    expect($xml)->toContain(route('winners.edition', 2026))
        ->toContain(route('winners.entry', [2026, $g['winner']->code]))
        ->toContain(route('winners.archive'))
        ->not->toContain('/winners/2027')
        ->not->toContain($g['notSelected']->code);
});
