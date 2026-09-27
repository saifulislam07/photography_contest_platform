<?php

use App\Actions\Editions\ActivateEdition;
use App\Enums\EditionPhase;
use App\Enums\UploadStatus;
use App\Jobs\ProcessUpload;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\FakeMultipartStorage;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->storage = new FakeMultipartStorage;
    $this->app->instance(MultipartStorage::class, $this->storage);

    $this->edition = Edition::factory()->create(['year' => 2031]);
    app(ActivateEdition::class)->handle($this->edition);
    $this->edition->forceFill(['current_phase' => EditionPhase::Regular])->save();

    $this->category = Category::factory()->for($this->edition)->create([
        'allowed_mimes' => ['image/jpeg', 'image/png'],
        'max_file_mb' => 50,
    ]);
    $this->user = User::factory()->create();
});

function startUpload(array $overrides = []): TestResponse
{
    return test()->postJson(route('uploads.store'), [
        'category_id' => test()->category->id,
        'filename' => 'My Holiday Photo.JPG',
        'type' => 'image/jpeg',
        'size' => 12_000_000,
        ...$overrides,
    ]);
}

describe('create', function () {
    it('starts a multipart upload and records it', function () {
        $this->actingAs($this->user);
        $response = startUpload()->assertCreated()->assertJsonStructure(['uploadId', 'key', 'upload' => ['id', 'status']]);

        $upload = Upload::sole();

        expect($upload->user_id)->toBe($this->user->id)
            ->and($upload->edition_id)->toBe($this->edition->id)
            ->and($upload->category_id)->toBe($this->category->id)
            ->and($upload->status)->toBe(UploadStatus::Pending)
            ->and($upload->original_name)->toBe('My Holiday Photo.JPG')
            ->and($upload->path)->toBe("originals/2031/{$this->user->id}/{$upload->id}.jpg")
            ->and($upload->path)->not->toContain('Holiday')
            ->and($response->json('uploadId'))->toBe($upload->s3_upload_id)
            ->and($this->storage->uploads[$upload->s3_upload_id]['contentType'])->toBe('image/jpeg');
    });

    it('rejects files the category does not accept', function (array $overrides, string $message) {
        $this->actingAs($this->user);

        startUpload($overrides)->assertUnprocessable()->assertJsonPath('errors.file.0', $message);

        expect(Upload::count())->toBe(0)->and($this->storage->uploads)->toBeEmpty();
    })->with([
        'type' => [['type' => 'image/gif'], 'This file type is not accepted. Allowed: JPEG, PNG.'],
        'size' => [['size' => 51 * 1024 * 1024], 'The file is larger than the 50 MB limit.'],
    ]);

    it('only accepts active categories of the current edition', function () {
        $this->actingAs($this->user);

        startUpload(['category_id' => Category::factory()->create()->id])->assertJsonValidationErrors('category_id');
        startUpload(['category_id' => Category::factory()->for($this->edition)->inactive()->create()->id])->assertJsonValidationErrors('category_id');
    });

    it('is closed outside the entry phases', function (EditionPhase $phase) {
        $this->edition->forceFill(['current_phase' => $phase])->save();

        $this->actingAs($this->user);
        startUpload()->assertForbidden();
    })->with([EditionPhase::Announced, EditionPhase::Closed, EditionPhase::Judging]);

    it('requires a logged-in, verified user', function () {
        startUpload()->assertUnauthorized();

        $this->actingAs(User::factory()->unverified()->create());
        startUpload()->assertForbidden();
    });

    it('limits how many unfinished uploads a user can have', function () {
        config(['uploads.max_pending_per_user' => 2]);
        $this->actingAs($this->user);

        startUpload()->assertCreated();
        startUpload()->assertCreated();
        startUpload()->assertJsonValidationErrors('file');
    });

    it('rate limits starting uploads', function () {
        config(['uploads.max_pending_per_user' => 100]);
        $this->actingAs($this->user);

        foreach (range(1, 30) as $ignored) {
            startUpload()->assertCreated();
        }

        startUpload()->assertTooManyRequests();
    });
});

describe('parts', function () {
    beforeEach(function () {
        $this->actingAs($this->user);
        startUpload();
        $this->upload = Upload::sole();
    });

    it('signs a part URL', function () {
        $this->postJson(route('uploads.parts.sign', $this->upload), ['partNumber' => 3])
            ->assertOk()
            ->assertJsonPath('url', "https://fake-bucket.test/{$this->upload->path}?uploadId={$this->upload->s3_upload_id}&partNumber=3&expires=15m");
    });

    it('validates the part number', function (mixed $partNumber) {
        $this->postJson(route('uploads.parts.sign', $this->upload), ['partNumber' => $partNumber])->assertJsonValidationErrors('partNumber');
    })->with([0, 10001, 'abc']);

    it('lists uploaded parts for resuming', function () {
        $this->storage->uploadPart($this->upload->s3_upload_id, 1, 5_000_000);
        $this->storage->uploadPart($this->upload->s3_upload_id, 2, 5_000_000);

        $this->getJson(route('uploads.parts.index', $this->upload))
            ->assertOk()
            ->assertJsonCount(2, 'parts')
            ->assertJsonPath('parts.1.PartNumber', 2);
    });
});

describe('complete', function () {
    beforeEach(function () {
        Queue::fake();
        $this->actingAs($this->user);
        startUpload(['size' => 12_000_000]);
        $this->upload = Upload::sole();
    });

    it('completes, verifies the size and queues processing', function () {
        $parts = [
            ['PartNumber' => 1, 'ETag' => $this->storage->uploadPart($this->upload->s3_upload_id, 1, 6_000_000)],
            ['PartNumber' => 2, 'ETag' => $this->storage->uploadPart($this->upload->s3_upload_id, 2, 6_000_000)],
        ];

        $this->postJson(route('uploads.complete', $this->upload), ['parts' => $parts])
            ->assertOk()
            ->assertJsonPath('upload.status', 'uploaded');

        expect($this->upload->fresh()->status)->toBe(UploadStatus::Uploaded)
            ->and($this->upload->fresh()->s3_upload_id)->toBeNull()
            ->and($this->storage->objects[$this->upload->path])->toBe(12_000_000);

        Queue::assertPushedOn('media', ProcessUpload::class, fn (ProcessUpload $job) => $job->upload->is($this->upload));
    });

    it('rejects and deletes an object whose size differs from the declared size', function () {
        $parts = [['PartNumber' => 1, 'ETag' => $this->storage->uploadPart($this->upload->s3_upload_id, 1, 9_000_000)]];

        $this->postJson(route('uploads.complete', $this->upload), ['parts' => $parts])
            ->assertUnprocessable()
            ->assertJsonPath('upload.status', 'rejected');

        expect($this->upload->fresh()->rejection_reason)->toContain('incomplete')
            ->and($this->storage->deleted)->toContain($this->upload->path);
        Queue::assertNothingPushed();
    });

    it('is idempotent when the browser retries after success', function () {
        $parts = [['PartNumber' => 1, 'ETag' => $this->storage->uploadPart($this->upload->s3_upload_id, 1, 12_000_000)]];

        $this->postJson(route('uploads.complete', $this->upload), ['parts' => $parts])->assertOk();
        $this->postJson(route('uploads.complete', $this->upload), ['parts' => $parts])->assertOk()->assertJsonPath('upload.status', 'uploaded');

        Queue::assertPushed(ProcessUpload::class, 1);
    });

    it('requires the parts list', function () {
        $this->postJson(route('uploads.complete', $this->upload), ['parts' => []])->assertJsonValidationErrors('parts');
    });
});

describe('abort', function () {
    it('aborts the multipart upload and forgets it', function () {
        $this->actingAs($this->user);
        startUpload();
        $upload = Upload::sole();

        $this->deleteJson(route('uploads.destroy', $upload))->assertNoContent();

        expect(Upload::count())->toBe(0)->and($this->storage->aborted)->toBe([$upload->s3_upload_id]);
    });

    it('leaves finished uploads alone', function () {
        $upload = Upload::factory()->for($this->user)->for($this->edition)->status(UploadStatus::Ready)->create();

        $this->actingAs($this->user)->deleteJson(route('uploads.destroy', $upload))->assertNoContent();

        expect($upload->fresh())->not->toBeNull();
    });
});

describe('ownership', function () {
    it('hides other people\'s uploads behind a 404', function () {
        $this->actingAs($this->user);
        startUpload();
        $upload = Upload::sole();

        $this->actingAs(User::factory()->create());

        $this->postJson(route('uploads.parts.sign', $upload), ['partNumber' => 1])->assertNotFound();
        $this->getJson(route('uploads.parts.index', $upload))->assertNotFound();
        $this->postJson(route('uploads.complete', $upload), ['parts' => [['PartNumber' => 1, 'ETag' => 'x']]])->assertNotFound();
        $this->deleteJson(route('uploads.destroy', $upload))->assertNotFound();
        $this->getJson(route('uploads.show', $upload))->assertNotFound();

        expect($upload->fresh()->status)->toBe(UploadStatus::Pending)->and($this->storage->aborted)->toBeEmpty();
    });

    it('does not sign parts for finished uploads', function () {
        $upload = Upload::factory()->for($this->user)->for($this->edition)->status(UploadStatus::Uploaded)->create();

        $this->actingAs($this->user)->postJson(route('uploads.parts.sign', $upload), ['partNumber' => 1])->assertStatus(409);
    });

    it('returns the upload status to its owner', function () {
        $upload = Upload::factory()->for($this->user)->for($this->edition)->status(UploadStatus::Uploaded)->create();

        $this->actingAs($this->user)->getJson(route('uploads.show', $upload))
            ->assertOk()
            ->assertJsonPath('upload.status', 'uploaded')
            ->assertJsonMissingPath('upload.path')
            ->assertJsonMissingPath('upload.s3_upload_id');
    });
});
