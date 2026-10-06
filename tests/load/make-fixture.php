<?php

/*
| Writes a colour JPEG of about the requested size for the k6 upload scenario: random
| noise (it does not compress) sized so the file lands near the target.
|
|   php tests/load/make-fixture.php 30 tests/load/fixtures/photo-30mb.jpg
*/

$targetMb = (float) ($argv[1] ?? 30);
$path = $argv[2] ?? __DIR__.'/fixtures/photo-30mb.jpg';
$target = (int) ($targetMb * 1048576);

if (! extension_loaded('gd')) {
    fwrite(STDERR, "The GD extension is required.\n");
    exit(1);
}

@mkdir(dirname($path), 0777, true);

// A noise tile; JPEG codes 8×8 blocks independently, so a tiled image is as large as pure noise.
$tile = imagecreatetruecolor(256, 256);
for ($y = 0; $y < 256; $y++) {
    for ($x = 0; $x < 256; $x++) {
        imagesetpixel($tile, $x, $y, random_int(0, 0xFFFFFF));
    }
}

$render = function (int $width) use ($tile, $path): int {
    $height = (int) round($width * 2 / 3);
    $image = imagecreatetruecolor($width, $height);
    for ($y = 0; $y < $height; $y += 256) {
        for ($x = 0; $x < $width; $x += 256) {
            imagecopy($image, $tile, $x, $y, 0, 0, 256, 256);
        }
    }
    imagejpeg($image, $path, 100);
    clearstatcache(true, $path);

    return (int) filesize($path);
};

$width = 3600;
for ($attempt = 0; $attempt < 4; $attempt++) {
    $size = $render($width);
    if (abs($size - $target) / $target < 0.05) {
        break;
    }
    $width = (int) round($width * sqrt($target / $size));
}

printf("%s: %.1f MB, %d px wide\n", $path, filesize($path) / 1048576, $width);
