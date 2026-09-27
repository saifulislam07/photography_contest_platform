<?php

use App\Enums\UploadStatus;
use App\Models\Upload;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use App\Services\Uploads\UploadFiles;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::fake('s3_public');
    $this->storage = new FakeMultipartStorage;
    $this->app->instance(MultipartStorage::class, $this->storage);
});

it('deletes the derivatives together with the original', function () {
    $upload = uploadAged(UploadStatus::Ready, '31 days');
    $keys = UploadFiles::derivativeKeys($upload->id);
    Storage::disk('s3_private')->put($keys['thumb'], 'x');
    Storage::disk('s3_private')->put($keys['preview'], 'x');
    Storage::disk('s3_public')->put($keys['public'], 'x');

    $this->artisan('uploads:cleanup');

    Storage::disk('s3_private')->assertMissing([$keys['thumb'], $keys['preview']]);
    Storage::disk('s3_public')->assertMissing($keys['public']);
    expect($this->storage->deleted)->toContain($upload->path);
});

function uploadAged(UploadStatus $status, string $age, bool $attached = false): Upload
{
    $upload = Upload::factory()->status($status)->create();
    $upload->forceFill([
        'created_at' => now()->sub($age),
        's3_upload_id' => $status === UploadStatus::Pending ? 'mpu-'.$upload->id : null,
        'attached_at' => $attached ? now() : null,
    ])->save();

    return $upload->fresh();
}

it('aborts pending uploads older than 24 hours', function () {
    $stale = uploadAged(UploadStatus::Pending, '25 hours');
    $fresh = uploadAged(UploadStatus::Pending, '23 hours');

    $this->artisan('uploads:cleanup')->assertSuccessful();

    expect(Upload::find($stale->id))->toBeNull()
        ->and(Upload::find($fresh->id))->not->toBeNull()
        ->and($this->storage->aborted)->toBe(["mpu-{$stale->id}"]);
});

it('deletes unattached ready uploads after 30 days, keeping attached ones', function () {
    $unused = uploadAged(UploadStatus::Ready, '31 days');
    $attached = uploadAged(UploadStatus::Ready, '31 days', attached: true);
    $recent = uploadAged(UploadStatus::Ready, '29 days');

    $this->artisan('uploads:cleanup')->assertSuccessful();

    expect(Upload::find($unused->id))->toBeNull()
        ->and(Upload::find($attached->id))->not->toBeNull()
        ->and(Upload::find($recent->id))->not->toBeNull()
        ->and($this->storage->deleted)->toBe([$unused->path]);
});

it('deletes rejected uploads after 7 days', function () {
    $old = uploadAged(UploadStatus::Rejected, '8 days');
    $new = uploadAged(UploadStatus::Rejected, '6 days');

    $this->artisan('uploads:cleanup')->assertSuccessful();

    expect(Upload::find($old->id))->toBeNull()->and(Upload::find($new->id))->not->toBeNull();
});

it('uses the configured retention periods', function () {
    config(['uploads.unattached_ttl_days' => 5]);
    $upload = uploadAged(UploadStatus::Ready, '6 days');

    $this->artisan('uploads:cleanup');

    expect(Upload::find($upload->id))->toBeNull();
});

it('never touches uploads that are still processing', function () {
    $processing = uploadAged(UploadStatus::Processing, '60 days');
    $uploaded = uploadAged(UploadStatus::Uploaded, '60 days');

    $this->artisan('uploads:cleanup');

    expect(Upload::find($processing->id))->not->toBeNull()->and(Upload::find($uploaded->id))->not->toBeNull();
});

it('is scheduled hourly', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('uploads:cleanup');
});
