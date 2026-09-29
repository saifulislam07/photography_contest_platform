<?php

namespace App\Services\Images;

use App\Services\Uploads\UploadFiles;
use App\Settings\WatermarkSettings;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Alignment;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;

/**
 * Writes the three derivatives of an original. All are re-encoded JPEGs with
 * metadata stripped (no EXIF, no GPS), keyed by the upload UUID only:
 *  - thumb   (400 px, private)  — owner and staff
 *  - preview (2400 px, private) — judges (signed URLs)
 *  - public  (1600 px, public, watermarked) — website
 */
class DerivativeGenerator
{
    public function __construct(
        private readonly ImageManager $images,
        private readonly WatermarkSettings $watermark,
    ) {
        //
    }

    /**
     * @return array{keys: array{thumb: string, preview: string, public: string}, analysis: GdImage}
     */
    public function generate(ImageInterface $original, string $uuid): array
    {
        /** @var array<string, array{long_edge: int, quality: int}> $spec */
        $spec = config('uploads.processing.derivatives');
        $keys = UploadFiles::derivativeKeys($uuid);

        // One big resize; the smaller versions come from the preview.
        $preview = (clone $original)->scaleDown($spec['preview']['long_edge'], $spec['preview']['long_edge']);
        $this->put('private', $keys['preview'], $this->jpeg($preview, $spec['preview']['quality']));

        $public = (clone $preview)->scaleDown($spec['public']['long_edge'], $spec['public']['long_edge']);
        $this->applyWatermark($public);
        $this->put('public', $keys['public'], $this->jpeg($public, $spec['public']['quality']));

        $thumb = (clone $preview)->scaleDown($spec['thumb']['long_edge'], $spec['thumb']['long_edge']);
        $thumbJpeg = $this->jpeg($thumb, $spec['thumb']['quality']);
        $this->put('private', $keys['thumb'], $thumbJpeg);

        $analysis = imagecreatefromstring($thumbJpeg);
        if (! $analysis instanceof GdImage) {
            throw new RuntimeException('Could not read back the thumbnail for analysis.');
        }

        return ['keys' => $keys, 'analysis' => $analysis];
    }

    /**
     * Only a private thumbnail (verification files: no preview, no public image).
     */
    public function thumbnail(ImageInterface $original, string $uuid): string
    {
        $spec = (array) config('uploads.processing.derivatives.thumb');
        $key = UploadFiles::derivativeKeys($uuid)['thumb'];
        $thumb = (clone $original)->scaleDown((int) $spec['long_edge'], (int) $spec['long_edge']);
        $this->put('private', $key, $this->jpeg($thumb, (int) $spec['quality']));

        return $key;
    }

    private function jpeg(ImageInterface $image, int $quality): string
    {
        // strip: drop EXIF (incl. GPS), XMP, comments. GD never writes metadata anyway.
        return (string) $image->encode(new JpegEncoder(quality: $quality, progressive: true, strip: true));
    }

    private function put(string $visibility, string $key, string $contents): void
    {
        $disk = $visibility === 'public' ? config('uploads.public_disk') : config('uploads.disk');

        Storage::disk((string) $disk)->put($key, $contents, ['visibility' => $visibility, 'ContentType' => 'image/jpeg']);
    }

    private function applyWatermark(ImageInterface $image): void
    {
        if (! $this->watermark->image || ! Storage::disk('public')->exists($this->watermark->image)) {
            return;
        }

        $mark = $this->images->decodeBinary((string) Storage::disk('public')->get($this->watermark->image));
        $mark->scaleDown((int) round($image->width() * max(5, min(60, $this->watermark->scale)) / 100));

        $margin = (int) round($image->width() * 0.03);

        $image->insert(
            $mark,
            $this->watermark->position === 'center' ? 0 : $margin,
            $this->watermark->position === 'center' ? 0 : $margin,
            Alignment::tryFrom($this->watermark->position) ?? Alignment::BOTTOM_RIGHT,
            max(0, min(100, $this->watermark->opacity)) / 100,
        );
    }
}
