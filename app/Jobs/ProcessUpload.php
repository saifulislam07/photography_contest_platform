<?php

namespace App\Jobs;

use App\Enums\ColorMode;
use App\Enums\UploadStatus;
use App\Events\UploadProcessed;
use App\Models\Category;
use App\Models\ImageHash;
use App\Models\Upload;
use App\Services\Images\DerivativeGenerator;
use App\Services\Images\ImageAnalyzer;
use App\Services\Images\ImageInspector;
use App\Services\Uploads\DuplicateDetector;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

/**
 * Validates, analyses and processes one uploaded original (queue: media).
 *
 * a. stream the original to a temp file
 * b. real MIME type + true dimensions → category rules (reject with a reason);
 *    monochrome categories get a colour check (flag, never reject)
 * c. sha256   d. EXIF/XMP summary (GPS: presence only)
 * e. 64-bit dHash → image_hashes, then duplicate search within the edition
 * f. thumb / preview / watermarked public derivatives, metadata stripped
 * g. status ready + UploadProcessed
 */
class ProcessUpload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Large originals (100 MB+) need time to download and decode. */
    public int $timeout = 600;

    public function __construct(public Upload $upload)
    {
        $this->onQueue('media');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(
        ImageInspector $inspector,
        ImageAnalyzer $analyzer,
        DerivativeGenerator $derivatives,
        DuplicateDetector $duplicates,
        ImageManager $images,
    ): void {
        $upload = $this->upload->fresh(['category']);

        if ($upload === null || ! in_array($upload->status, [UploadStatus::Uploaded, UploadStatus::Processing], true)) {
            return; // deleted, or already processed (retry after success)
        }

        $upload->forceFill(['status' => UploadStatus::Processing])->save();

        $temp = $this->download($upload);

        try {
            $upload->isVerification()
                ? $this->processVerification($upload, $temp, $inspector, $derivatives, $images)
                : $this->process($upload, $temp, $inspector, $analyzer, $derivatives, $duplicates, $images);
        } finally {
            @unlink($temp);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->upload->fresh()?->forceFill([
            'status' => UploadStatus::Failed,
            'rejection_reason' => __('We could not process this file. Please upload it again.'),
        ])->save();

        Log::error('ProcessUpload failed', ['upload' => $this->upload->id, 'error' => $exception?->getMessage()]);
    }

    private function process(
        Upload $upload,
        string $temp,
        ImageInspector $inspector,
        ImageAnalyzer $analyzer,
        DerivativeGenerator $derivatives,
        DuplicateDetector $duplicates,
        ImageManager $images,
    ): void {
        /** @var Category $category */
        $category = $upload->category;
        $rules = $category->uploadRules();

        // b. What the file really is — never trust the name or the declared type.
        $facts = $inspector->inspect($temp);

        if ($facts['mime'] === null || ! str_starts_with($facts['mime'], 'image/') || $facts['width'] === null || $facts['height'] === null) {
            $this->reject($upload, __('This file is not a valid image.'));

            return;
        }

        if (! $rules->allowsMime($facts['mime'])) {
            $this->reject($upload, __('This file is really a :type image, which this category does not accept. Allowed: :allowed.', [
                'type' => strtoupper(substr($facts['mime'], 6)),
                'allowed' => implode(', ', $rules->allowedExtensions()),
            ]));

            return;
        }

        if ((int) config('uploads.processing.max_pixels') < $facts['width'] * $facts['height']) {
            $this->reject($upload, __('The image is too large to process (:w × :h px).', ['w' => $facts['width'], 'h' => $facts['height']]));

            return;
        }

        if ($errors = $rules->dimensionErrors($facts['width'], $facts['height'])) {
            $this->reject($upload, implode(' ', $errors));

            return;
        }

        // c. + d.
        $sha256 = (string) hash_file('sha256', $temp);
        $meta = $inspector->metadata($temp, $facts['mime']);

        // Decode (needs memory for big originals).
        ini_set('memory_limit', (string) config('uploads.processing.memory_limit'));

        try {
            $image = $images->decodePath($temp)->orient();
        } catch (Throwable $e) {
            if ($facts['mime'] === 'image/tiff' && ! extension_loaded('imagick')) {
                throw new RuntimeException('TIFF processing requires the Imagick PHP extension.', previous: $e);
            }

            $this->reject($upload, __('The image could not be read. The file may be damaged — please export it again.'));

            return;
        }

        // f. derivatives (+ a small GD copy for analysis)
        $generated = $derivatives->generate($image, $upload->id);
        unset($image);

        // Monochrome categories: flag suspected colour images (admins decide).
        $monochrome = [];
        if ($category->color_mode === ColorMode::Monochrome) {
            $ratio = $analyzer->colourRatio($generated['analysis'], (int) config('uploads.processing.monochrome.chroma_tolerance'));
            $monochrome = [
                'colour_ratio' => $ratio,
                'monochrome_suspect' => $ratio > (float) config('uploads.processing.monochrome.max_colour_ratio'),
            ];
        }

        // e. perceptual hash + duplicates
        $phash = $analyzer->dHash($generated['analysis']);
        imagedestroy($generated['analysis']);

        $upload->forceFill([
            'sha256' => $sha256,
            'width' => $facts['width'],
            'height' => $facts['height'],
        ]);

        ImageHash::query()->updateOrCreate(
            ['upload_id' => $upload->id],
            ['edition_id' => $upload->edition_id, 'user_id' => $upload->user_id, 'phash' => $phash, 'sha256' => $sha256],
        );

        $duplicateCount = $duplicates->detect($upload, $phash, $sha256);

        // g.
        $upload->forceFill([
            'status' => UploadStatus::Ready,
            'rejection_reason' => null,
            'meta' => [
                ...$meta,
                ...$monochrome,
                'real_mime' => $facts['mime'],
                // GD cannot convert colour profiles; non-sRGB originals are flagged (see docs/storage.md).
                'needs_srgb_conversion' => $meta['colour_profile'] !== null && ! str_contains((string) $meta['colour_profile'], 'sRGB'),
                'derivatives' => $generated['keys'],
                'duplicate_count' => $duplicateCount,
            ],
        ])->save();

        UploadProcessed::dispatch($upload);
    }

    /**
     * Verification files (RAW, originals, releases) are evidence, not contest
     * images: no category rules, no public derivatives, no duplicate search.
     * Record the fingerprint and whatever EXIF can be read, and make a
     * thumbnail when the file is an ordinary image.
     */
    private function processVerification(Upload $upload, string $temp, ImageInspector $inspector, DerivativeGenerator $derivatives, ImageManager $images): void
    {
        $facts = $inspector->inspect($temp);
        $mime = $facts['mime'] ?? 'application/octet-stream';

        // TIFF-based RAW formats (NEF, CR2, DNG, ARW…) carry readable EXIF.
        $exifMime = in_array($mime, ['image/jpeg', 'image/tiff'], true) ? $mime : 'image/tiff';
        $meta = [];

        try {
            $meta = $inspector->metadata($temp, $exifMime);
        } catch (Throwable) {
            // Unreadable metadata is not a reason to refuse evidence.
        }

        $thumb = null;

        if (in_array($mime, ['image/jpeg', 'image/png', 'image/tiff', 'image/webp'], true)
            && ($facts['width'] ?? 0) * ($facts['height'] ?? 0) <= (int) config('uploads.processing.max_pixels')) {
            ini_set('memory_limit', (string) config('uploads.processing.memory_limit'));

            try {
                $thumb = $derivatives->thumbnail($images->decodePath($temp)->orient(), $upload->id);
            } catch (Throwable) {
                $thumb = null; // e.g. TIFF without Imagick: keep the file, just no preview
            }
        }

        $upload->forceFill([
            'status' => UploadStatus::Ready,
            'rejection_reason' => null,
            'sha256' => (string) hash_file('sha256', $temp),
            'width' => $facts['width'],
            'height' => $facts['height'],
            'meta' => [...$meta, 'real_mime' => $mime, 'derivatives' => $thumb ? ['thumb' => $thumb] : []],
        ])->save();

        UploadProcessed::dispatch($upload);
    }

    private function reject(Upload $upload, string $reason): void
    {
        $upload->forceFill(['status' => UploadStatus::Rejected, 'rejection_reason' => mb_substr($reason, 0, 500)])->save();

        UploadProcessed::dispatch($upload);
    }

    private function download(Upload $upload): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'upload-');
        $source = Storage::disk($upload->disk)->readStream($upload->path);

        if ($temp === false || ! is_resource($source)) {
            throw new RuntimeException("Original of upload {$upload->id} could not be read.");
        }

        $target = fopen($temp, 'wb');
        stream_copy_to_stream($source, $target);
        fclose($target);
        fclose($source);

        return $temp;
    }
}
