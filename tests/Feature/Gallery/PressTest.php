<?php

require_once __DIR__.'/GallerySupport.php';
require_once __DIR__.'/../Operations/OperationsTestSupport.php';

use App\Enums\PressRequestStatus;
use App\Enums\Role;
use App\Jobs\BuildShowcase;
use App\Mail\TemplateMail;
use App\Models\Post;
use App\Models\PressAsset;
use App\Models\PressRequest;
use App\Services\Gallery\PressAccess;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use App\Settings\GeneralSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TestImages;

/*
 * Phase 21: the press area — releases, press kit, award images, and downloads that need
 * an approved request and short-lived signed links.
 */

beforeEach(function () {
    fakeGalleryDisks();
    Mail::fake();
    $general = app(GeneralSettings::class);
    $general->press_email = 'press@awards.test';
    $general->save();
});

function pressAsset(): PressAsset
{
    Storage::disk('local')->put('press-kit/logo.png', TestImages::png(400, 200));
    $asset = new PressAsset(['title' => 'Logo pack', 'credit_line' => '© The Awards', 'is_published' => true]);
    $asset->forceFill(['disk' => 'local', 'path' => 'press-kit/logo.png', 'original_name' => 'logo.png', 'mime' => 'image/png', 'size' => 1234])->save();

    return $asset;
}

function approvedPress(int $days = 30): PressRequest
{
    $press = PressRequest::query()->create(['name' => 'Arjun Mehta', 'outlet' => 'Lens Weekly', 'email' => 'arjun@lens.test']);
    $press->forceFill(['status' => PressRequestStatus::Approved, 'access_expires_at' => now()->addDays($days)])->save();

    return $press;
}

it('shows releases, the press kit and award images to everyone, without download links', function () {
    $g = galleryEdition();
    pressAsset();
    Post::factory()->create(['title' => ['en' => 'Winners announced'], 'tags' => ['press'], 'published_at' => now()->subDay()]);
    Post::factory()->create(['title' => ['en' => 'Editing tips'], 'tags' => ['tips'], 'published_at' => now()->subDay()]);

    $this->get('/press')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Press')
        ->has('releases', 1)
        ->where('releases.0.title', 'Winners announced')
        ->where('assets.0.title', 'Logo pack')
        ->where('assets.0.download', null)
        ->has('images', 2) // the two award-winning entries
        ->where('images.0.files.0.download', null)
        ->where('images.0.credit', '© Monsoon Market Photographer')
        ->where('access', null));
});

it('takes a press request and tells the requester and the press office', function () {
    $this->post('/press/requests', ['name' => 'Maya Lin', 'outlet' => 'Daily Frame', 'email' => 'Maya@Frame.test'])
        ->assertSessionHasErrors('credit');

    $this->post('/press/requests', ['name' => 'Maya Lin', 'outlet' => 'Daily Frame', 'email' => 'Maya@Frame.test', 'credit' => '1'])
        ->assertRedirect()->assertSessionHas('status');

    expect(PressRequest::sole())->status->toBe(PressRequestStatus::Pending)->email->toBe('maya@frame.test');
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'press.request_received' && $mail->hasTo('maya@frame.test'));
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'press.request_staff' && $mail->hasTo('press@awards.test'));

    // Asking again while pending does not create a second request.
    $this->post('/press/requests', ['name' => 'Maya Lin', 'outlet' => 'Daily Frame', 'email' => 'maya@frame.test', 'credit' => '1']);
    expect(PressRequest::count())->toBe(1);
});

it('lets press staff approve a request, which emails a personal link that opens the downloads', function () {
    $g = galleryEdition();
    $asset = pressAsset();
    $press = PressRequest::query()->create(['name' => 'Maya Lin', 'outlet' => 'Daily Frame', 'email' => 'maya@frame.test']);

    $this->actingAs(opsStaff(Role::Support))
        ->post(route('admin.press.requests.decide', $press), ['decision' => 'approved'])
        ->assertRedirect()->assertSessionHas('status');

    expect($press->fresh())->status->toBe(PressRequestStatus::Approved)
        ->and($press->fresh()->access_expires_at->isFuture())->toBeTrue();

    $accessUrl = null;
    Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail) use (&$accessUrl) {
        $accessUrl = $mail->data['access_url'] ?? null;

        return $mail->key === 'press.access_granted' && $mail->hasTo('maya@frame.test');
    });
    auth()->logout();

    $this->get($accessUrl)->assertRedirect(route('press'));

    $page = $this->get('/press')->assertInertia(fn (Assert $page) => $page
        ->where('access.outlet', 'Daily Frame')
        ->where('assets.0.download', fn ($url) => str_contains((string) $url, '/press/download/'))
        ->where('images.0.files.0.download', fn ($url) => str_contains((string) $url, '/press/download/')));

    $assetUrl = $page->viewData('page')['props']['assets'][0]['download'];
    $this->get($assetUrl)->assertOk()->assertDownload('logo.png');

    $imageUrl = $page->viewData('page')['props']['images'][0]['files'][0]['download'];
    $this->get($imageUrl)->assertOk()->assertDownload();

    expect($press->fresh()->downloads_count)->toBe(2);

    $this->post('/press/leave')->assertRedirect();
    $this->get('/press')->assertInertia(fn (Assert $page) => $page->where('access', null));
});

it('refuses downloads without approval, after expiry, after revocation or with a changed link', function () {
    $asset = pressAsset();
    $access = app(PressAccess::class);

    $pending = PressRequest::query()->create(['name' => 'P', 'outlet' => 'O', 'email' => 'p@o.test']);
    $this->get($access->downloadUrl($pending, 'asset', $asset->id))->assertForbidden();

    $approved = approvedPress();
    $url = $access->downloadUrl($approved, 'asset', $asset->id);
    $this->get($url)->assertOk();
    $this->get($url.'x')->assertForbidden(); // tampered signature
    $this->get(route('press.download', [$approved, 'asset', $asset->id]))->assertForbidden(); // unsigned

    $this->travel(61)->minutes();
    $this->get($url)->assertForbidden(); // the link itself expired
    $this->travelBack();

    $approved->forceFill(['status' => PressRequestStatus::Revoked])->save();
    $this->get($access->downloadUrl($approved, 'asset', $asset->id))->assertForbidden();

    $expired = approvedPress();
    $expired->forceFill(['access_expires_at' => now()->subMinute()])->save();
    $this->get($access->downloadUrl($expired, 'asset', $asset->id))->assertForbidden();
    $this->get(URL::temporarySignedRoute('press.access', now()->addDay(), ['pressRequest' => $expired->id]))->assertRedirect(route('press'));
    $this->get('/press')->assertInertia(fn (Assert $page) => $page->where('access', null));
});

it('only serves award images of published editions', function () {
    $published = galleryEdition(2026);
    $embargoed = galleryEdition(2027, published: false);
    BuildShowcase::dispatchSync($published['edition']);
    $access = app(PressAccess::class);
    $press = approvedPress();

    $image = fn ($entry) => $entry->images()->first()->id;

    $this->get($access->downloadUrl($press, 'image', $image($published['winner'])))->assertOk();
    $this->get($access->downloadUrl($press, 'image', $image($published['finalist'])))->assertNotFound(); // no award
    $this->get($access->downloadUrl($press, 'image', $image($embargoed['winner'])))->assertNotFound(); // embargoed
});

it('keeps the press admin to press staff', function () {
    $press = PressRequest::query()->create(['name' => 'P', 'outlet' => 'O', 'email' => 'p@o.test']);

    $this->actingAs(opsStaff(Role::Finance))->get(route('admin.press.requests.index'))->assertForbidden();
    $this->actingAs(opsStaff(Role::Finance))->post(route('admin.press.requests.decide', $press), ['decision' => 'approved'])->assertForbidden();
    $this->actingAs(opsStaff(Role::ContestManager))->get(route('admin.press.requests.index'))->assertOk()->assertSee('P');

    // Declining emails the reason.
    $this->actingAs(opsStaff(Role::ContestManager))->post(route('admin.press.requests.decide', $press), ['decision' => 'rejected', 'note' => 'Not a media outlet.']);
    expect($press->fresh()->status)->toBe(PressRequestStatus::Rejected);
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'press.request_declined' && ($mail->data['note'] ?? null) === 'Not a media outlet.');

    // A declined request cannot be revoked.
    $this->actingAs(opsStaff(Role::ContestManager))->post(route('admin.press.requests.decide', $press), ['decision' => 'revoked'])->assertSessionHas('error');
});

it('manages press kit files with a private file and a public preview', function () {
    $manager = opsStaff(Role::ContestManager);

    $this->actingAs($manager)->post(route('admin.press.assets.store'), [
        'title' => 'Jury portraits', 'credit_line' => '© The Awards', 'is_published' => '1',
        'file' => UploadedFile::fake()->createWithContent('jury.jpg', TestImages::jpeg(800, 600)),
    ])->assertRedirect(route('admin.press.assets.index'));

    $asset = PressAsset::sole();
    Storage::disk('local')->assertExists($asset->path);
    Storage::disk('public')->assertExists($asset->preview_path);
    expect($asset->original_name)->toBe('jury.jpg');

    $this->actingAs($manager)->delete(route('admin.press.assets.destroy', $asset))->assertRedirect();
    Storage::disk('local')->assertMissing($asset->path);
    expect(PressAsset::count())->toBe(0);
});

it('deletes press requests 24 months on, unless their access is still running', function () {
    $this->app->instance(MultipartStorage::class, new FakeMultipartStorage);
    $old = PressRequest::query()->create(['name' => 'Old', 'outlet' => 'O', 'email' => 'old@o.test']);
    $old->forceFill(['created_at' => now()->subMonths(25)])->save();
    $running = approvedPress(10);
    $running->forceFill(['created_at' => now()->subMonths(25)])->save();
    $recent = PressRequest::query()->create(['name' => 'New', 'outlet' => 'O', 'email' => 'new@o.test']);

    $this->artisan('privacy:retention')->assertSuccessful();

    expect(PressRequest::query()->pluck('id')->sort()->values()->all())->toBe(collect([$running->id, $recent->id])->sort()->values()->all());
});

it('stores post tags from a comma-separated list', function () {
    $this->actingAs(opsStaff(Role::ContestManager))->post(route('admin.posts.store'), [
        'title' => ['en' => 'Results press release'],
        'tags' => 'Press, Results ,press,,',
        'published_at' => now()->subHour()->format('Y-m-d\TH:i'),
    ])->assertRedirect();

    expect(Post::query()->latest('id')->first()->tags)->toBe(['press', 'results'])
        ->and(Post::query()->tagged('press')->count())->toBe(1);
});
