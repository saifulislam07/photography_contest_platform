<?php

namespace App\Services\Entries;

use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\PrivateMediaUrls;

/**
 * What the admin photo viewer needs for one upload: a thumbnail, a large
 * preview (signed, short-lived) and the EXIF summary. Rendered with
 * <x-admin::photo>; clicking opens the viewer (resources/js/admin/photo-viewer.js).
 */
class AdminPhotos
{
    public function __construct(
        private readonly PrivateMediaUrls $media,
        private readonly ExifSummary $exif,
    ) {
        //
    }

    /**
     * @return array{thumb: string|null, preview: string|null, exif: array<string, string>}|null
     */
    public function for(?User $viewer, ?Upload $upload): ?array
    {
        if ($upload === null) {
            return null;
        }

        $thumb = $this->media->url($viewer, $upload, 'thumb');
        $hasPreview = ! $upload->isVerification();

        return [
            'thumb' => $thumb,
            'preview' => ($hasPreview ? $this->media->url($viewer, $upload, 'preview') : null) ?? $thumb,
            'exif' => $this->exif->lines($upload),
        ];
    }
}
