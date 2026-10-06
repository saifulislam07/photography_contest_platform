<?php

namespace App\Services\Gallery;

use App\Models\Upload;
use App\Services\Images\Watermarker;
use App\Services\Uploads\UploadFiles;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Throwable;

/**
 * Images of the winners gallery (Phase 21), made once results are published:
 *  - showcase/{uuid}/{640,960,1280,2048}.webp on the public disk, from the 2400 px judging
 *    preview, for responsive grids and the lightbox. Finalists keep the watermark; award
 *    winners lose it when Settings → Gallery & press says so.
 *  - press/{uuid}.jpg on the private disk: the high-resolution download for approved press,
 *    from the original (long edge up to PRESS_LONG_EDGE; the preview if the original is gone).
 * All re-encoded (no metadata, no GPS). Pages fall back to the 1600 px public derivative
 * until these exist.
 */
class ShowcaseImages
{
    // 960 is what most phones pick (about 412 CSS px at 2× density).
    public const WIDTHS = [640, 960, 1280, 2048];

    public const PRESS_LONG_EDGE = 4000;

    public function __construct(
        private readonly ImageManager $images,
        private readonly Watermarker $watermarker,
    ) {
        //
    }

    public static function key(string $uuid, int $width): string
    {
        return "showcase/{$uuid}/{$width}.webp";
    }

    public static function pressKey(string $uuid): string
    {
        return "press/{$uuid}.jpg";
    }

    /**
     * Whether the gallery images exist in the wanted form.
     */
    public function isBuilt(Upload $upload, bool $watermarked): bool
    {
        $meta = (array) ($upload->meta['showcase'] ?? []);

        return $meta !== [] && ($meta['watermarked'] ?? null) === $watermarked;
    }

    public function hasPressImage(Upload $upload): bool
    {
        return (bool) ($upload->meta['showcase']['press'] ?? false);
    }

    public function build(Upload $upload, bool $watermarked, bool $withPressImage): bool
    {
        $source = $this->decode(UploadFiles::diskFor('preview'), UploadFiles::derivativeKeys($upload->id)['preview']);

        if ($source === null) {
            return false;
        }

        $widths = [];
        foreach (self::WIDTHS as $width) {
            if ($width > max($source->width(), $source->height()) && $widths !== []) {
                break; // never upscale; keep at least one size
            }

            $image = (clone $source)->scaleDown($width, $width);
            if ($watermarked) {
                $this->watermarker->apply($image);
            }

            Storage::disk(UploadFiles::diskFor('public'))->put(
                self::key($upload->id, $width),
                (string) $image->encode(new WebpEncoder(quality: match (true) {
                    $width >= 2048 => 80, $width >= 1280 => 74, default => 70
                }, strip: true)),
                ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable'],
            );
            $widths[] = $width;
        }

        if ($withPressImage) {
            $press = ($this->decode($upload->disk, $upload->path) ?? $source)->scaleDown(self::PRESS_LONG_EDGE, self::PRESS_LONG_EDGE);

            Storage::disk(UploadFiles::diskFor('preview'))->put(
                self::pressKey($upload->id),
                (string) $press->encode(new JpegEncoder(quality: 92, progressive: true, strip: true)),
                ['visibility' => 'private', 'ContentType' => 'image/jpeg'],
            );
        }

        $meta = (array) $upload->meta;
        $meta['showcase'] = [
            'widths' => $widths,
            'watermarked' => $watermarked,
            'press' => $withPressImage,
            'built_at' => now()->toIso8601ZuluString(),
        ];
        $upload->forceFill(['meta' => $meta])->save();

        return true;
    }

    /**
     * Responsive image data for the browser.
     *
     * @return array{src: string, srcset: string, width: int, height: int}
     */
    public function photo(Upload $upload): array
    {
        $disk = Storage::disk(UploadFiles::diskFor('public'));
        $widths = array_map('intval', (array) ($upload->meta['showcase']['widths'] ?? []));
        $ratio = $upload->width && $upload->height ? $upload->height / $upload->width : 2 / 3;

        if ($widths !== []) {
            $default = in_array(1280, $widths, true) ? 1280 : max($widths);

            return [
                'src' => $disk->url(self::key($upload->id, $default)),
                'srcset' => implode(', ', array_map(fn (int $w) => $disk->url(self::key($upload->id, $w)).' '.$w.'w', $widths)),
                'width' => 1280,
                'height' => (int) round(1280 * $ratio),
            ];
        }

        // Before the gallery images are built: the watermarked public derivative.
        $public = $disk->url(UploadFiles::derivativeKeys($upload->id)['public']);

        return ['src' => $public, 'srcset' => $public.' 1600w', 'width' => 1600, 'height' => (int) round(1600 * $ratio)];
    }

    /**
     * The largest public image (disk key), for the Open Graph card.
     */
    public function largestKey(Upload $upload): string
    {
        $widths = array_map('intval', (array) ($upload->meta['showcase']['widths'] ?? []));

        return $widths !== [] ? self::key($upload->id, max($widths)) : UploadFiles::derivativeKeys($upload->id)['public'];
    }

    public function delete(Upload $upload): void
    {
        foreach (self::WIDTHS as $width) {
            Storage::disk(UploadFiles::diskFor('public'))->delete(self::key($upload->id, $width));
        }

        Storage::disk(UploadFiles::diskFor('preview'))->delete(self::pressKey($upload->id));
    }

    private function decode(string $disk, string $key): ?ImageInterface
    {
        try {
            $storage = Storage::disk($disk);

            return $storage->exists($key) ? $this->images->decodeBinary((string) $storage->get($key)) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
