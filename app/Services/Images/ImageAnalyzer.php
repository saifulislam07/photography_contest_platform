<?php

namespace App\Services\Images;

use GdImage;

/**
 * Pixel analysis on a small GD image (the 400 px thumbnail is plenty):
 * a 64-bit difference hash (dHash) and a monochrome check.
 */
class ImageAnalyzer
{
    /**
     * 64-bit dHash: shrink to 9×8 greyscale and compare each pixel with its right neighbour.
     * Returned as an unsigned decimal string (fits MySQL BIGINT UNSIGNED; PHP ints are signed).
     */
    public function dHash(GdImage $image): string
    {
        $small = imagecreatetruecolor(9, 8);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 9, 8, imagesx($image), imagesy($image));

        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $bits .= $this->luma($small, $x, $y) > $this->luma($small, $x + 1, $y) ? '1' : '0';
            }
        }

        return self::bitsToDecimal($bits);
    }

    /**
     * Share of clearly coloured pixels (0–1). Near 0 for black-and-white work.
     */
    public function colourRatio(GdImage $image, int $chromaTolerance): float
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $step = max(1, (int) floor(sqrt($width * $height / 40_000))); // sample ~40k pixels
        $coloured = 0;
        $total = 0;

        for ($y = 0; $y < $height; $y += $step) {
            for ($x = 0; $x < $width; $x += $step) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                if (max(abs($r - $g), abs($g - $b), abs($r - $b)) > $chromaTolerance) {
                    $coloured++;
                }
                $total++;
            }
        }

        return round($coloured / $total, 4); // the loop always samples at least one pixel
    }

    /**
     * Number of differing bits between two 64-bit hashes (unsigned decimal strings).
     */
    public static function hammingDistance(string $a, string $b): int
    {
        $x = self::decimalToBits($a);
        $y = self::decimalToBits($b);
        $distance = 0;

        for ($i = 0; $i < 64; $i++) {
            $distance += (int) ($x[$i] !== $y[$i]);
        }

        return $distance;
    }

    public static function bitsToDecimal(string $bits): string
    {
        $decimal = '0';
        foreach (str_split($bits) as $bit) {
            $decimal = bcadd(bcmul($decimal, '2'), $bit);
        }

        return $decimal;
    }

    public static function decimalToBits(string $decimal): string
    {
        $bits = '';
        for ($i = 0; $i < 64; $i++) {
            $bits = bcmod($decimal, '2').$bits;
            $decimal = bcdiv($decimal, '2', 0);
        }

        return $bits;
    }

    private function luma(GdImage $image, int $x, int $y): float
    {
        $rgb = imagecolorat($image, $x, $y);

        return 0.299 * (($rgb >> 16) & 0xFF) + 0.587 * (($rgb >> 8) & 0xFF) + 0.114 * ($rgb & 0xFF);
    }
}
