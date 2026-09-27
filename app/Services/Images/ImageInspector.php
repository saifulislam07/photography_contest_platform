<?php

namespace App\Services\Images;

/**
 * Reads facts about an image file without trusting its name or declared type:
 * real MIME type, true dimensions, a safe EXIF/XMP summary, colour profile.
 */
class ImageInspector
{
    /**
     * @return array{mime: string|null, width: int|null, height: int|null}
     */
    public function inspect(string $path): array
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $path) : false;

        // Header-only read: safe for huge files, needed before any decoding.
        $size = @getimagesize($path);

        return [
            'mime' => is_string($mime) ? strtolower($mime) : null,
            'width' => $size ? (int) $size[0] : null,
            'height' => $size ? (int) $size[1] : null,
        ];
    }

    /**
     * Camera data for the entry detail pages and verification (Phase 17).
     * GPS coordinates are NEVER returned — only whether the file had them.
     *
     * @return array<string, string|int|float|bool|null>
     */
    public function metadata(string $path, string $mime): array
    {
        $exif = in_array($mime, ['image/jpeg', 'image/tiff'], true) ? (@exif_read_data($path, null, true) ?: []) : [];
        $ifd0 = $exif['IFD0'] ?? [];
        $sub = $exif['EXIF'] ?? [];
        $xmp = $this->xmp($path);

        $gpsInExif = array_intersect_key($exif['GPS'] ?? [], array_flip(['GPSLatitude', 'GPSLongitude'])) !== [];

        return [
            'camera_make' => $this->text($ifd0['Make'] ?? null),
            'camera_model' => $this->text($ifd0['Model'] ?? null),
            'lens' => $this->text($sub['LensModel'] ?? $sub['UndefinedTag:0xA434'] ?? $xmp['lens'] ?? null),
            'focal_length_mm' => $this->rational($sub['FocalLength'] ?? null),
            'aperture' => $this->rational($sub['FNumber'] ?? null),
            'shutter' => $this->shutter($sub['ExposureTime'] ?? null),
            'iso' => $this->iso($sub),
            'taken_at' => $this->dateTime($sub['DateTimeOriginal'] ?? $ifd0['DateTime'] ?? null),
            'software' => $this->text($ifd0['Software'] ?? $xmp['creator_tool'] ?? null),
            'gps_present' => $gpsInExif || $xmp['gps'],
            'colour_profile' => $this->iccDescription($path),
        ];
    }

    /**
     * Minimal XMP read (lens, creator tool, GPS presence) from the start of the file.
     *
     * @return array{lens: string|null, creator_tool: string|null, gps: bool}
     */
    private function xmp(string $path): array
    {
        $handle = @fopen($path, 'rb');
        $head = $handle ? (string) fread($handle, 512 * 1024) : '';
        if ($handle) {
            fclose($handle);
        }

        $packet = preg_match('#<x:xmpmeta.*?</x:xmpmeta>#s', $head, $m) ? $m[0] : '';

        $read = function (string $name) use ($packet): ?string {
            $quoted = preg_quote($name, '#');
            if (preg_match('#'.$quoted.'="([^"]*)"#', $packet, $m) || preg_match('#<'.$quoted.'>([^<]*)</'.$quoted.'>#', $packet, $m)) {
                return html_entity_decode($m[1], ENT_QUOTES | ENT_XML1);
            }

            return null;
        };

        return [
            'lens' => $read('aux:Lens') ?? $read('exifEX:LensModel'),
            'creator_tool' => $read('xmp:CreatorTool'),
            'gps' => $packet !== '' && (str_contains($packet, 'exif:GPSLatitude') || str_contains($packet, 'exif:GPSLongitude')),
        ];
    }

    /**
     * Description of an embedded ICC profile in a JPEG (APP2 "ICC_PROFILE"), e.g. "Adobe RGB (1998)".
     */
    public function iccDescription(string $path): ?string
    {
        $handle = @fopen($path, 'rb');
        $head = $handle ? (string) fread($handle, 256 * 1024) : '';
        if ($handle) {
            fclose($handle);
        }

        $offset = strpos($head, "ICC_PROFILE\0");
        if ($offset === false) {
            return null;
        }

        $profile = substr($head, $offset + 14);
        $desc = strpos($profile, 'desc');
        if ($desc === false) {
            return 'embedded';
        }

        // Pull the first readable run of text after the 'desc' tag data.
        return preg_match('/(sRGB[^\x00]{0,40}|Adobe RGB[^\x00]{0,20}|Display P3[^\x00]{0,10}|ProPhoto[^\x00]{0,20}|[A-Za-z][A-Za-z0-9 ().-]{3,40})/', substr($profile, $desc, 400), $m)
            ? trim($m[1])
            : 'embedded';
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = trim(str_replace("\0", '', mb_convert_encoding($value, 'UTF-8', 'UTF-8')));

        return $clean === '' ? null : mb_substr($clean, 0, 120);
    }

    private function rational(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        if (is_string($value) && preg_match('#^(\d+)/(\d+)$#', $value, $m) && (int) $m[2] !== 0) {
            return round((int) $m[1] / (int) $m[2], 2);
        }

        return null;
    }

    private function shutter(mixed $value): ?string
    {
        // Exact value: rounding to 2 decimals would turn 1/250 s (0.004) into 0.
        $seconds = match (true) {
            is_numeric($value) => (float) $value,
            is_string($value) && preg_match('#^(\d+)/(\d+)$#', $value, $m) && (int) $m[2] !== 0 => (int) $m[1] / (int) $m[2],
            default => null,
        };

        if ($seconds === null || $seconds <= 0) {
            return null;
        }

        return $seconds >= 1 ? rtrim(rtrim(number_format($seconds, 1), '0'), '.').'s' : '1/'.(int) round(1 / $seconds);
    }

    /**
     * @param  array<string, mixed>  $sub
     */
    private function iso(array $sub): ?int
    {
        $iso = $sub['ISOSpeedRatings'] ?? $sub['PhotographicSensitivity'] ?? null;
        $iso = is_array($iso) ? reset($iso) : $iso;

        return is_numeric($iso) ? (int) $iso : null;
    }

    private function dateTime(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})/', $value, $m)) {
            return null;
        }

        return "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}";
    }
}
