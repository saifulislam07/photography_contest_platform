<?php

use App\Enums\EntryStatus;
use App\Enums\PrivacyRequestStatus;
use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Mail\TemplateMail;
use App\Models\CookieConsent;
use App\Models\Entry;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\PrivacyRequest;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Operations/OperationsTestSupport.php';

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    fakePrivateMedia();
    // Originals are deleted through the multipart storage API (S3 in production).
    $this->storage = new FakeMultipartStorage;
    $this->app->instance(MultipartStorage::class, $this->storage);

    $this->edition = emailEdition(now()->addDays(30)->toDateTimeString());
    $this->user = User::factory()->withRole(Role::Photographer)->create(['email' => 'ayesha@example.com', 'password' => 'secret-pass']);
    $this->user->profileOrCreate()->forceFill(['city' => 'Dhaka', 'phone' => '+8801700000000'])->save();
});

function entryWithStoredOriginal(User $user, Entry $entry): Upload
{
    $upload = Upload::factory()->for($user)->status(UploadStatus::Ready)->create([
        'edition_id' => $entry->edition_id, 'category_id' => $entry->category_id, 'disk' => 's3_private', 'path' => 'originals/2027/'.$user->id.'/'.$entry->code.'.jpg',
    ]);
    Storage::disk('s3_private')->put($upload->path, 'original-bytes');
    Storage::disk('s3_private')->put("thumbs/{$upload->id}.jpg", 'thumb');
    $entry->images()->create(['upload_id' => $upload->id, 'position' => 1]);

    return $upload;
}

// --- Export ---------------------------------------------------------------------

it('exports a ZIP of the user\'s data and emails a link', function () {
    $entry = entryFor($this->user, $this->edition, EntryStatus::Submitted);
    entryWithStoredOriginal($this->user, $entry);
    $order = paidOrderFor($this->user, $this->edition, [$entry]);
    CookieConsent::query()->create(['consent_id' => 'c1', 'user_id' => $this->user->id, 'categories' => ['necessary']]);

    $this->actingAs($this->user)->post(route('account.privacy.export'))->assertSessionHas('status', 'export-requested');

    $request = PrivacyRequest::query()->sole();
    expect($request->status)->toBe(PrivacyRequestStatus::Ready)->and($request->expires_at?->isFuture())->toBeTrue();

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($request->path));
    $files = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->sort()->values()->all();
    $profile = json_decode((string) $zip->getFromName('profile.json'), true);
    $entries = json_decode((string) $zip->getFromName('entries.json'), true);
    $orders = json_decode((string) $zip->getFromName('orders.json'), true);
    $consents = json_decode((string) $zip->getFromName('consents.json'), true);
    $images = json_decode((string) $zip->getFromName('images.json'), true);
    $zip->close();

    expect($files)->toBe(['README.txt', 'consents.json', 'emails.json', 'entries.json', 'images.json', 'orders.json', 'profile.json'])
        ->and($profile['account']['email'])->toBe('ayesha@example.com')
        ->and($profile['profile']['phone'])->toBe('+8801700000000')
        ->and($entries[0]['code'])->toBe($entry->code)
        ->and($orders[0]['number'])->toBe($order->number)
        ->and($consents['cookies'][0]['categories'])->toBe(['necessary'])
        ->and($images[0]['download_url'])->toStartWith('https://signed.test/originals/');

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'privacy.export_ready' && $m->hasTo('ayesha@example.com'));

    $this->actingAs($this->user)->get(route('account.privacy.download', $request))->assertOk()->assertDownload();
    $this->actingAs(User::factory()->withRole(Role::Photographer)->create())->get(route('account.privacy.download', $request))->assertForbidden();

    // One per day.
    $this->actingAs($this->user)->post(route('account.privacy.export'))->assertSessionHasErrors('export');

    // The file goes after the download window.
    $this->travel(PrivacyRequest::EXPORT_DAYS + 1)->days();
    $this->artisan('privacy:process')->assertSuccessful();
    expect($request->fresh()->status)->toBe(PrivacyRequestStatus::Expired)
        ->and(Storage::disk('local')->exists($request->path))->toBeFalse();
});

// --- Deletion -------------------------------------------------------------------

it('schedules deletion behind the password, with a grace period and cancel', function () {
    $this->actingAs($this->user)->post(route('account.privacy.deletion'), ['password' => 'wrong'])->assertSessionHasErrors('password');

    $this->actingAs($this->user)->post(route('account.privacy.deletion'), ['password' => 'secret-pass'])->assertSessionHas('status', 'deletion-scheduled');

    $request = PrivacyRequest::query()->sole();
    expect($request->scheduled_for?->isSameDay(now()->addDays(14)))->toBeTrue();
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'privacy.deletion_scheduled');

    $this->actingAs($this->user)->delete(route('account.privacy.deletion.cancel'))->assertSessionHas('status', 'deletion-cancelled');
    expect($request->fresh()->status)->toBe(PrivacyRequestStatus::Cancelled);

    $this->travel(15)->days();
    $this->artisan('privacy:process');
    expect(User::query()->find($this->user->id))->not->toBeNull();
});

it('deletes everything, files included, for a user who never paid', function () {
    $entry = entryFor($this->user, $this->edition, EntryStatus::Draft);
    $upload = entryWithStoredOriginal($this->user, $entry);
    (new NewsletterSubscriber(['email' => 'ayesha@example.com', 'locale' => 'en']))->issueToken();

    $this->actingAs($this->user)->post(route('account.privacy.deletion'), ['password' => 'secret-pass']);
    $this->travel(14 * 24 * 60 + 1)->minutes();
    $this->artisan('privacy:process')->assertSuccessful();

    expect(User::query()->find($this->user->id))->toBeNull()
        ->and(Entry::withTrashed()->find($entry->id))->toBeNull()
        ->and(Upload::query()->find($upload->id))->toBeNull()
        ->and($this->storage->deleted)->toContain($upload->path)
        ->and(Storage::disk('s3_private')->exists("thumbs/{$upload->id}.jpg"))->toBeFalse()
        ->and(NewsletterSubscriber::query()->count())->toBe(0);

    $request = PrivacyRequest::query()->sole();
    expect($request->status)->toBe(PrivacyRequestStatus::Completed)->and($request->outcome)->toBe('deleted')->and($request->user_id)->toBeNull();

    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'privacy.deletion_completed' && $m->hasTo('ayesha@example.com'));
});

it('anonymises a paying user but keeps orders and submitted entries', function () {
    $submitted = entryFor($this->user, $this->edition, EntryStatus::Submitted);
    $keptUpload = entryWithStoredOriginal($this->user, $submitted);
    $draft = entryFor($this->user, $this->edition, EntryStatus::Draft);
    $draftUpload = entryWithStoredOriginal($this->user, $draft);
    $order = paidOrderFor($this->user, $this->edition, [$submitted]);

    $this->actingAs($this->user)->post(route('account.privacy.deletion'), ['password' => 'secret-pass']);
    $this->travel(15)->days();
    $this->artisan('privacy:process')->assertSuccessful();

    $user = User::query()->findOrFail($this->user->id);
    expect($user->email)->toBe("deleted-{$user->id}@deleted.invalid")
        ->and($user->name)->toBe('Deleted user')
        ->and($user->anonymized_at)->not->toBeNull()
        ->and($user->blocked_at)->not->toBeNull()
        ->and($user->profile()->exists())->toBeFalse()
        ->and($user->getRoleNames()->all())->toBe([]);

    expect(Order::query()->find($order->id)?->user_id)->toBe($user->id)
        ->and(Entry::query()->find($submitted->id))->not->toBeNull()
        ->and($this->storage->deleted)->not->toContain($keptUpload->path)
        ->and(Entry::withTrashed()->find($draft->id))->toBeNull()
        ->and(Upload::query()->find($draftUpload->id))->toBeNull()
        ->and($this->storage->deleted)->toContain($draftUpload->path);

    expect(PrivacyRequest::query()->sole()->outcome)->toBe('anonymized');

    // The old credentials no longer work.
    auth()->logout();
    $this->post('/login', ['email' => 'ayesha@example.com', 'password' => 'secret-pass'])->assertSessionHasErrors('email');
});

// --- Admin -----------------------------------------------------------------------

it('lists privacy requests for support and lets them cancel a deletion', function () {
    $this->actingAs($this->user)->post(route('account.privacy.deletion'), ['password' => 'secret-pass']);
    $request = PrivacyRequest::query()->sole();

    $support = opsStaff(Role::Support);
    $this->actingAs($support)->get(route('admin.privacy.index'))->assertOk()->assertSee('Account deletion')->assertSee('ayesha@example.com');
    $this->actingAs(opsStaff(Role::Finance))->get(route('admin.privacy.index'))->assertForbidden();

    $this->actingAs($support)->post(route('admin.privacy.cancel', $request))->assertRedirect();
    expect($request->fresh()->status)->toBe(PrivacyRequestStatus::Cancelled);
});
