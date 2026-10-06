<?php

namespace App\Services\Uploads;

use App\Models\Upload;
use App\Services\Gallery\ShowcaseImages;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Where an upload's files live, and removing all of them.
 * Keys are built from the UUID only — never from the user's file name.
 */
class UploadFiles
{
    public const DERIVATIVES = ['thumb', 'preview', 'public'];

    /**
     * @return array{thumb: string, preview: string, public: string}
     */
    public static function derivativeKeys(string $uuid): array
    {
        return [
            'thumb' => "thumbs/{$uuid}.jpg",
            'preview' => "previews/{$uuid}.jpg",
            'public' => "public/{$uuid}.jpg",
        ];
    }

    public static function diskFor(string $kind): string
    {
        return (string) ($kind === 'public' ? config('uploads.public_disk') : config('uploads.disk'));
    }

    /**
     * Delete the original (if stored) and every derivative. Missing files are fine.
     */
    public function deleteAll(Upload $upload, MultipartStorage $storage): void
    {
        $storage->delete($upload->path);

        foreach (self::derivativeKeys($upload->id) as $kind => $key) {
            try {
                Storage::disk(self::diskFor($kind))->delete($key);
            } catch (Throwable $e) {
                report($e);
            }
        }

        // Winners gallery and press images (Phase 21).
        try {
            app(ShowcaseImages::class)->delete($upload);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
