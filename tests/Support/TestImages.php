<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Fixture images generated on the fly (no binary files in the repo).
 */
final class TestImages
{
    /**
     * A JPEG with some structure (so hashes are meaningful).
     *
     * @param  'colour'|'grey'|'white'  $style
     */
    public static function jpeg(int $width, int $height, string $style = 'colour', int $seed = 1, int $quality = 90): string
    {
        $image = self::draw($width, $height, $style, $seed);
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    public static function png(int $width, int $height): string
    {
        $image = self::draw($width, $height, 'colour', 3);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * Solid-colour transparent-edged PNG, for the watermark.
     */
    public static function watermarkPng(int $size = 200): string
    {
        $image = imagecreatetruecolor($size, $size);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 10, 10, $size - 10, $size - 10, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * The same picture slightly altered (brightness + re-encode) — a near duplicate.
     */
    public static function nearCopy(string $jpeg): string
    {
        $image = imagecreatefromstring($jpeg) ?: throw new RuntimeException('bad jpeg');
        imagefilter($image, IMG_FILTER_BRIGHTNESS, 6);
        ob_start();
        imagejpeg($image, null, 70);

        return (string) ob_get_clean();
    }

    /**
     * Insert an EXIF APP1 segment (camera data + GPS coordinates) into a JPEG.
     */
    public static function withExif(string $jpeg): string
    {
        $ascii = fn (string $s) => [2, strlen($s) + 1, $s."\0"];
        $rational = fn (int ...$pairs) => [5, intdiv(count($pairs), 2), pack('V*', ...$pairs)];

        $exifEntries = [
            0x829A => $rational(1, 250),            // ExposureTime 1/250
            0x829D => $rational(28, 10),            // FNumber f/2.8
            0x8827 => [3, 1, pack('v', 400)."\0\0"], // ISO 400
            0x9003 => $ascii('2026:05:04 17:30:12'), // DateTimeOriginal
            0x920A => $rational(35, 1),             // FocalLength 35mm
            0xA434 => $ascii('XF35mmF1.4 R'),       // LensModel
        ];
        $gpsEntries = [
            0x0001 => $ascii('N'),
            0x0002 => $rational(23, 1, 48, 1, 3600, 100), // 23° 48' 36.00"
            0x0003 => $ascii('E'),
            0x0004 => $rational(90, 1, 24, 1, 1800, 100),
        ];
        $ifd0 = fn (int $exifOffset, int $gpsOffset) => [
            0x010F => $ascii('FUJIFILM'),
            0x0110 => $ascii('X-T5'),
            0x0131 => $ascii('Adobe Lightroom'),
            0x8769 => [4, 1, pack('V', $exifOffset)],
            0x8825 => [4, 1, pack('V', $gpsOffset)],
        ];

        $ifd0Size = strlen(self::ifd($ifd0(0, 0), 8));
        $exifOffset = 8 + $ifd0Size;
        $exifSize = strlen(self::ifd($exifEntries, $exifOffset));
        $gpsOffset = $exifOffset + $exifSize;

        $tiff = 'II*'."\0".pack('V', 8)
            .self::ifd($ifd0($exifOffset, $gpsOffset), 8)
            .self::ifd($exifEntries, $exifOffset)
            .self::ifd($gpsEntries, $gpsOffset);

        $payload = "Exif\0\0".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    /**
     * One TIFF IFD (little-endian) with its out-of-line data right after it.
     *
     * @param  array<int, array{0: int, 1: int, 2: string}>  $entries  tag => [type, count, bytes]
     */
    private static function ifd(array $entries, int $offset): string
    {
        ksort($entries);
        $dataOffset = $offset + 2 + 12 * count($entries) + 4;
        $head = pack('v', count($entries));
        $data = '';

        foreach ($entries as $tag => [$type, $count, $bytes]) {
            if (strlen($bytes) <= 4) {
                $head .= pack('vvV', $tag, $type, $count).str_pad($bytes, 4, "\0");
            } else {
                $head .= pack('vvVV', $tag, $type, $count, $dataOffset + strlen($data));
                $data .= $bytes.(strlen($bytes) % 2 ? "\0" : '');
            }
        }

        return $head.pack('V', 0).$data;
    }

    /**
     * @param  'colour'|'grey'|'white'  $style
     */
    private static function draw(int $width, int $height, string $style, int $seed): \GdImage
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));

        if ($style === 'white') {
            return $image;
        }

        for ($i = 0; $i < 25; $i++) {
            [$r, $g, $b] = $style === 'grey'
                ? array_fill(0, 3, mt_rand(0, 255))
                : [mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)];

            $x = mt_rand(0, $width);
            $y = mt_rand(0, $height);
            imagefilledellipse($image, $x, $y, mt_rand($width / 8, $width / 2), mt_rand($height / 8, $height / 2), imagecolorallocate($image, $r, $g, $b));
        }

        return $image;
    }
}
