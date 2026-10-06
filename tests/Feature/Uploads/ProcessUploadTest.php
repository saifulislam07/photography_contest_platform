<?php

use App\Enums\ColorMode;
use App\Enums\UploadStatus;
use App\Events\UploadProcessed;
use App\Jobs\ProcessUpload;
use App\Models\Category;
use App\Models\Edition;
use App\Models\ImageHash;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Models\User;
use App\Services\Images\ImageAnalyzer;
use App\Services\Uploads\UploadFiles;
use App\Settings\WatermarkSettings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TestImages;

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::fake('s3_public');
    Storage::fake('public');

    $this->edition = Edition::factory()->create(['year' => 2031]);
    $this->category = Category::factory()->for($this->edition)->create([
        'allowed_mimes' => ['image/jpeg'],
        'min_long_edge_px' => 1920,
        'max_file_mb' => 50,
    ]);
    $this->user = User::factory()->create();
});

/**
 * An upload whose original is already stored (what CompleteUpload leaves behind).
 */
function storedUpload(string $bytes, array $overrides = []): Upload
{
    $upload = Upload::factory()->create([
        'user_id' => test()->user->id,
        'edition_id' => test()->edition->id,
        'category_id' => test()->category->id,
        'original_name' => 'Holiday in Sylhet.jpg',
        'declared_mime' => 'image/jpeg',
        'declared_size' => strlen($bytes),
        ...$overrides,
    ]);
    $upload->forceFill([
        'status' => UploadStatus::Uploaded,
        'path' => "originals/2031/{$upload->user_id}/{$upload->id}.jpg",
    ])->save();

    Storage::disk('s3_private')->put($upload->path, $bytes);

    return $upload;
}

function process(Upload $upload): Upload
{
    ProcessUpload::dispatchSync($upload);

    return $upload->fresh();
}

it('processes a valid JPEG into ready with derivatives, hash and metadata', function () {
    Event::fake([UploadProcessed::class]);
    $bytes = TestImages::jpeg(3000, 2000);

    $upload = process(storedUpload($bytes));

    expect($upload->status)->toBe(UploadStatus::Ready)
        ->and($upload->width)->toBe(3000)
        ->and($upload->height)->toBe(2000)
        ->and($upload->sha256)->toBe(hash('sha256', $bytes))
        ->and($upload->meta['real_mime'])->toBe('image/jpeg')
        ->and($upload->meta['gps_present'])->toBeFalse()
        ->and(ImageHash::where('upload_id', $upload->id)->value('sha256'))->toBe($upload->sha256);

    $keys = UploadFiles::derivativeKeys($upload->id);
    $sizes = [
        'thumb' => getimagesizefromstring(Storage::disk('s3_private')->get($keys['thumb'])),
        'preview' => getimagesizefromstring(Storage::disk('s3_private')->get($keys['preview'])),
        'public' => getimagesizefromstring(Storage::disk('s3_public')->get($keys['public'])),
    ];

    expect([$sizes['thumb'][0], $sizes['thumb'][1]])->toBe([400, 267])
        ->and([$sizes['preview'][0], $sizes['preview'][1]])->toBe([2400, 1600])
        ->and([$sizes['public'][0], $sizes['public'][1]])->toBe([1600, 1067])
        ->and($upload->meta['derivatives'])->toEqual($keys); // MySQL JSON reorders keys

    Event::assertDispatched(UploadProcessed::class, fn ($e) => $e->upload->is($upload));
});

it('never puts the original file name in any storage key', function () {
    $upload = process(storedUpload(TestImages::jpeg(2400, 1600)));

    $allKeys = [
        ...Storage::disk('s3_private')->allFiles(),
        ...Storage::disk('s3_public')->allFiles(),
    ];

    expect($allKeys)->not->toBeEmpty();
    foreach ($allKeys as $key) {
        expect($key)->toContain($upload->id)->not->toContain('Holiday')->not->toContain('Sylhet');
    }
});

it('rejects an image that is too small, with a readable reason', function () {
    Event::fake([UploadProcessed::class]);

    $upload = process(storedUpload(TestImages::jpeg(1200, 800)));

    expect($upload->status)->toBe(UploadStatus::Rejected)
        ->and($upload->rejection_reason)->toBe('The long edge is 1200px; it must be at least 1920px.')
        ->and(Storage::disk('s3_private')->allFiles('previews'))->toBeEmpty();
    Event::assertDispatched(UploadProcessed::class);
});

it('rejects a PNG disguised with a .jpg name and JPEG type', function () {
    $upload = process(storedUpload(TestImages::png(2400, 1600)));

    expect($upload->status)->toBe(UploadStatus::Rejected)
        ->and($upload->rejection_reason)->toContain('really a PNG image')
        ->and($upload->rejection_reason)->toContain('Allowed: JPEG');
});

it('rejects a non-image disguised as a JPEG', function () {
    $upload = process(storedUpload(str_repeat('not an image ', 5000)));

    expect($upload->status)->toBe(UploadStatus::Rejected)
        ->and($upload->rejection_reason)->toBe('This file is not a valid image.');
});

it('refuses decompression bombs before decoding', function () {
    config(['uploads.processing.max_pixels' => 1_000_000]);

    $upload = process(storedUpload(TestImages::jpeg(2400, 1600)));

    expect($upload->status)->toBe(UploadStatus::Rejected)
        ->and($upload->rejection_reason)->toContain('too large to process');
});

it('flags (but accepts) colour images in a monochrome category', function (string $style, bool $suspect) {
    $this->category->update(['color_mode' => ColorMode::Monochrome]);

    $upload = process(storedUpload(TestImages::jpeg(2400, 1600, $style)));

    expect($upload->status)->toBe(UploadStatus::Ready)
        ->and($upload->meta['monochrome_suspect'])->toBe($suspect);
})->with([
    'black and white' => ['grey', false],
    'colour' => ['colour', true],
]);

it('does not run the colour check for "any colour" categories', function () {
    $upload = process(storedUpload(TestImages::jpeg(2400, 1600)));

    expect($upload->meta)->not->toHaveKey('monochrome_suspect');
});

it('extracts EXIF, records only that GPS existed, and strips metadata from derivatives', function () {
    $upload = process(storedUpload(TestImages::withExif(TestImages::jpeg(2400, 1600))));

    expect($upload->status)->toBe(UploadStatus::Ready)
        ->and($upload->meta)->toMatchArray([
            'camera_make' => 'FUJIFILM',
            'camera_model' => 'X-T5',
            'lens' => 'XF35mmF1.4 R',
            'focal_length_mm' => 35.0,
            'aperture' => 2.8,
            'shutter' => '1/250',
            'iso' => 400,
            'taken_at' => '2026-05-04 17:30:12',
            'software' => 'Adobe Lightroom',
            'gps_present' => true,
        ]);

    // No coordinates anywhere in what we store.
    expect(json_encode($upload->meta))->not->toContain('23/1')->not->toContain('GPSLatitude')->not->toContain('90/1');

    // Derivatives carry no EXIF at all (so no GPS, no camera serials).
    foreach (UploadFiles::derivativeKeys($upload->id) as $kind => $key) {
        $path = tempnam(sys_get_temp_dir(), 'deriv');
        file_put_contents($path, Storage::disk(UploadFiles::diskFor($kind))->get($key));
        $exif = @exif_read_data($path, null, true) ?: [];
        unlink($path);

        expect($exif)->not->toHaveKey('GPS')->and($exif['IFD0']['Make'] ?? null)->toBeNull();
    }
});

it('watermarks only the public derivative', function () {
    Storage::disk('public')->put('watermark/mark.png', TestImages::watermarkPng());
    $settings = app(WatermarkSettings::class);
    $settings->image = 'watermark/mark.png';
    $settings->position = 'bottom-right';
    $settings->opacity = 100;
    $settings->scale = 20;
    $settings->save();

    $upload = process(storedUpload(TestImages::jpeg(2400, 1600, 'white')));
    $keys = UploadFiles::derivativeKeys($upload->id);

    $pixel = function (string $disk, string $key, float $fx, float $fy): array {
        $image = imagecreatefromstring(Storage::disk($disk)->get($key));
        $rgb = imagecolorat($image, (int) (imagesx($image) * $fx), (int) (imagesy($image) * $fy));

        return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
    };

    // Near the bottom-right corner (inside the watermark) the public image is red...
    [$r, $g, $b] = $pixel('s3_public', $keys['public'], 0.88, 0.85);
    expect($r)->toBeGreaterThan(200)->and($g)->toBeLessThan(60)->and($b)->toBeLessThan(60);

    // ...while the judges' preview stays clean.
    [$r, $g, $b] = $pixel('s3_private', $keys['preview'], 0.88, 0.85);
    expect(min($r, $g, $b))->toBeGreaterThan(240);
});

describe('duplicates', function () {
    it('flags a near duplicate by the same user', function () {
        $original = TestImages::jpeg(2400, 1600, 'colour', 7);
        $first = process(storedUpload($original));
        $second = process(storedUpload(TestImages::nearCopy($original)));

        $match = UploadDuplicate::where('upload_id', $second->id)->sole();

        expect($match->matched_upload_id)->toBe($first->id)
            ->and($match->exact)->toBeFalse()
            ->and($match->same_user)->toBeTrue()
            ->and($match->distance)->toBeLessThanOrEqual(config('uploads.processing.duplicate_max_distance'))
            ->and($second->meta['duplicate_count'])->toBe(1);
    });

    it('flags an exact copy uploaded by someone else', function () {
        $bytes = TestImages::jpeg(2400, 1600, 'colour', 8);
        $first = process(storedUpload($bytes));
        $other = User::factory()->create();
        $second = process(storedUpload($bytes, ['user_id' => $other->id]));

        $match = UploadDuplicate::where('upload_id', $second->id)->sole();

        expect($match->matched_upload_id)->toBe($first->id)
            ->and($match->exact)->toBeTrue()
            ->and($match->distance)->toBe(0)
            ->and($match->same_user)->toBeFalse();
    });

    it('flags only the closest matches of a widely copied picture', function () {
        config(['uploads.processing.duplicate_max_matches' => 2]);
        $bytes = TestImages::jpeg(2400, 1600, 'colour', 9);

        foreach (range(1, 3) as $copy) {
            process(storedUpload($bytes, ['user_id' => User::factory()->create()->id]));
        }
        $last = process(storedUpload($bytes, ['user_id' => User::factory()->create()->id]));

        expect(UploadDuplicate::where('upload_id', $last->id)->count())->toBe(2)
            ->and($last->meta['duplicate_count'])->toBe(2);
    });

    it('does not flag different pictures or other editions', function () {
        process(storedUpload(TestImages::jpeg(2400, 1600, 'colour', 11)));
        $different = process(storedUpload(TestImages::jpeg(2400, 1600, 'colour', 99)));

        $otherEdition = Edition::factory()->create();
        $otherCategory = Category::factory()->for($otherEdition)->create(['allowed_mimes' => ['image/jpeg'], 'min_long_edge_px' => 1000]);
        $sameBytesElsewhere = process(storedUpload(TestImages::jpeg(2400, 1600, 'colour', 11), [
            'edition_id' => $otherEdition->id,
            'category_id' => $otherCategory->id,
        ]));

        expect(UploadDuplicate::where('upload_id', $different->id)->count())->toBe(0)
            ->and(UploadDuplicate::where('upload_id', $sameBytesElsewhere->id)->count())->toBe(0);
    });
});

it('is idempotent and skips uploads that are not waiting for processing', function () {
    $upload = process(storedUpload(TestImages::jpeg(2400, 1600)));
    $hashesBefore = ImageHash::count();

    ProcessUpload::dispatchSync($upload); // already ready → no-op

    expect(ImageHash::count())->toBe($hashesBefore)->and($upload->fresh()->status)->toBe(UploadStatus::Ready);
});

it('marks the upload failed when all retries are exhausted', function () {
    $upload = storedUpload(TestImages::jpeg(2400, 1600));

    (new ProcessUpload($upload))->failed(new RuntimeException('disk exploded'));

    expect($upload->fresh()->status)->toBe(UploadStatus::Failed)
        ->and($upload->fresh()->rejection_reason)->toContain('could not process');
});

it('is configured for big files on the media queue', function () {
    $job = new ProcessUpload(storedUpload(TestImages::jpeg(10, 10)));

    expect($job->queue)->toBe('media')
        ->and($job->tries)->toBe(3)
        ->and($job->timeout)->toBe(600)
        ->and($job->backoff())->toBe([30, 120, 600]);
});

it('computes a stable 64-bit hash and Hamming distances', function () {
    $analyzer = app(ImageAnalyzer::class);
    $a = imagecreatefromstring(TestImages::jpeg(800, 600, 'colour', 5));
    $b = imagecreatefromstring(TestImages::jpeg(800, 600, 'colour', 5));

    expect($analyzer->dHash($a))->toBe($analyzer->dHash($b))
        ->and(ImageAnalyzer::bitsToDecimal(str_repeat('1', 64)))->toBe('18446744073709551615')
        ->and(ImageAnalyzer::decimalToBits('18446744073709551615'))->toBe(str_repeat('1', 64))
        ->and(ImageAnalyzer::hammingDistance('0', '18446744073709551615'))->toBe(64)
        ->and(ImageAnalyzer::hammingDistance('5', '6'))->toBe(2);
});
