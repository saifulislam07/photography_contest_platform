<?php

namespace App\Services\Gallery;

use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\ImageManager;
use Intervention\Image\Typography\FontFactory;

/**
 * The 1200 × 630 share card of a winning entry (Phase 21): the photograph, cropped to
 * fill, with a dark band carrying the award, the title and — when the photographer
 * allows it — their name.
 */
class OgImageRenderer
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const BAND = 236;

    public function __construct(private readonly ImageManager $images)
    {
        //
    }

    /**
     * @param  array{eyebrow: string, title: string, byline: ?string, site: string}  $text
     */
    public function render(string $photo, array $text): string
    {
        $card = $this->images->decodeBinary($photo)->cover(self::WIDTH, self::HEIGHT);

        $top = self::HEIGHT - self::BAND;
        $card->drawRectangle(fn (RectangleFactory $band) => $band->size(self::WIDTH, self::BAND)->at(0, $top)->background('rgba(12, 12, 12, 0.78)'));

        $left = 56;

        $card->text(mb_strtoupper($text['eyebrow']), $left, $top + 46, fn (FontFactory $font) => $font
            ->filename(resource_path('fonts/DejaVuSans-Bold.ttf'))->size(22)->color('#e8c66a')->align('left', 'top'));

        $card->text($this->fit($text['title'], 40), $left, $top + 86, fn (FontFactory $font) => $font
            ->filename(resource_path('fonts/DejaVuSerif.ttf'))->size(46)->color('#ffffff')->align('left', 'top'));

        $footer = trim(($text['byline'] ? $text['byline'].'   ·   ' : '').$text['site']);
        $card->text($this->fit($footer, 90), $left, $top + 170, fn (FontFactory $font) => $font
            ->filename(resource_path('fonts/DejaVuSans.ttf'))->size(22)->color('#d4d4d4')->align('left', 'top'));

        return (string) $card->encode(new JpegEncoder(quality: 84, progressive: true, strip: true));
    }

    private function fit(string $text, int $chars): string
    {
        return mb_strlen($text) > $chars ? rtrim(mb_substr($text, 0, $chars - 1)).'…' : $text;
    }
}
