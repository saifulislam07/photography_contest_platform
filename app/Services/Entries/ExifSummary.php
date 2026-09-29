<?php

namespace App\Services\Entries;

use App\Models\Upload;

/**
 * The EXIF details staff see next to an image (label => value), from the
 * metadata ProcessUpload read from the original file. Empty values are left out.
 */
class ExifSummary
{
    /**
     * @return array<string, string>
     */
    public function lines(?Upload $upload): array
    {
        $meta = (array) ($upload->meta ?? []);
        $camera = trim(($meta['camera_make'] ?? '').' '.($meta['camera_model'] ?? ''));

        return array_filter([
            'Camera' => $camera,
            'Lens' => (string) ($meta['lens'] ?? ''),
            'Focal length' => isset($meta['focal_length_mm']) ? rtrim(rtrim(number_format((float) $meta['focal_length_mm'], 1), '0'), '.').' mm' : '',
            'Aperture' => isset($meta['aperture']) ? 'f/'.ltrim((string) $meta['aperture'], 'fF/') : '',
            'Shutter' => isset($meta['shutter']) ? rtrim((string) $meta['shutter'], 's').' s' : '',
            'ISO' => (string) ($meta['iso'] ?? ''),
            'Taken' => (string) ($meta['taken_at'] ?? ''),
            'Software' => (string) ($meta['software'] ?? ''),
            'GPS in file' => isset($meta['gps_present']) ? ($meta['gps_present'] ? 'Yes (stripped)' : 'No') : '',
            'Size' => $upload?->width ? "{$upload->width} × {$upload->height} px" : '',
            'Colour profile' => (string) ($meta['colour_profile'] ?? ''),
            'File' => (string) ($upload->original_name ?? ''),
        ], fn (string $value) => $value !== '');
    }
}
