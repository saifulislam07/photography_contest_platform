<?php

namespace Database\Seeders\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Demo photos for the DemoSeeder.
 *
 * Landscapes come from Lorem Picsum (Unsplash-licensed photos), portraits from
 * Pravatar. Every download is cached in storage/app/demo-images, so re-seeding is
 * fast and works offline once cached; without network a generated gradient is used.
 */
class DemoImages
{
    private string $cacheDir;

    public function __construct(?string $cacheDir = null)
    {
        $this->cacheDir = $cacheDir ?? storage_path('app/demo-images');
        File::ensureDirectoryExists($this->cacheDir);
    }

    /**
     * A landscape photo, the same one for the same seed.
     */
    public function photo(string $seed, int $width = 2000, int $height = 1333): string
    {
        return $this->cached("photo-{$seed}-{$width}x{$height}.jpg", "https://picsum.photos/seed/{$seed}/{$width}/{$height}", $width, $height);
    }

    /**
     * A specific Lorem Picsum photo (hand-picked ids so subjects match their category).
     */
    public function photoById(int $id, int $width = 2000, int $height = 1333): string
    {
        return $this->cached("picsum-{$id}-{$width}x{$height}.jpg", "https://picsum.photos/id/{$id}/{$width}/{$height}", $width, $height);
    }

    /**
     * A square portrait (1–70 are distinct people on Pravatar).
     */
    public function portrait(int $number): string
    {
        $number = (($number - 1) % 70) + 1;

        return $this->cached("portrait-{$number}.jpg", "https://i.pravatar.cc/600?img={$number}", 600, 600);
    }

    private function cached(string $name, string $url, int $width, int $height): string
    {
        $path = "{$this->cacheDir}/{$name}";

        if (is_file($path) && filesize($path) > 1000) {
            return $path;
        }

        try {
            $response = Http::timeout(30)->retry(2, 500)->get($url);

            if ($response->successful() && str_starts_with((string) $response->header('Content-Type'), 'image/')) {
                File::put($path, $response->body());

                return $path;
            }
        } catch (Throwable) {
            // offline: fall through to a generated placeholder
        }

        return $this->placeholder($path, $width, $height, crc32($name));
    }

    private function placeholder(string $path, int $width, int $height, int $seed): string
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($width, $height);
        [$r, $g, $b] = [mt_rand(40, 200), mt_rand(40, 200), mt_rand(40, 200)];

        for ($y = 0; $y < $height; $y++) {
            $t = $y / $height;
            imageline($image, 0, $y, $width, $y, imagecolorallocate($image, (int) ($r * (1 - $t)), (int) ($g * (1 - $t / 2)), (int) min(255, $b + 40 * $t)));
        }

        imagejpeg($image, $path, 85);

        return $path;
    }
}
