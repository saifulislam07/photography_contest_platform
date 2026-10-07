<?php

namespace App\Services\Marketing;

use App\Settings\BrandingSettings;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Typography\FontFactory;

/**
 * Draws a share card (Phase 24) in the site's colours: the photograph (the entry's
 * watermarked public image) and a white panel with the headline ("I entered",
 * "Shortlisted", "Winner"), the contest and the category.
 *
 * square: 1080 × 1080, photo above the panel; landscape: 1200 × 630, photo on the left.
 */
class ShareCardRenderer
{
    /** Width of the photograph on a landscape card; the text panel takes the rest. */
    private const LANDSCAPE_PHOTO = 560;

    public function __construct(
        private readonly ImageManager $images,
        private readonly BrandingSettings $branding,
    ) {
        //
    }

    /**
     * @param  array{eyebrow: string, headline: string, lines: list<string>, footer: string}  $text
     */
    public function render(string $format, string $photo, array $text): string
    {
        [$width, $height] = $format === 'square' ? [1080, 1080] : [1200, 630];
        $card = $this->images->createImage($width, $height)->fill('#ffffff');
        $picture = $this->images->decodeBinary($photo);

        if ($format === 'square') {
            $card->insert($picture->cover($width, 700));
            $this->panel($card, 64, 700 + 52, $width - 128, $text, 76, 28);
        } else {
            $card->insert($picture->cover(self::LANDSCAPE_PHOTO, $height));
            $this->panel($card, self::LANDSCAPE_PHOTO + 52, 70, $width - self::LANDSCAPE_PHOTO - 96, $text, 56, 24);
        }

        // A thin accent rule along the panel's top or left edge.
        $accent = $this->branding->primary_color ?: '#c8102e';
        $card->drawRectangle(fn (RectangleFactory $r) => $format === 'square'
            ? $r->size($width, 8)->at(0, 700)->background($accent)
            : $r->size(8, $height)->at(self::LANDSCAPE_PHOTO, 0)->background($accent));

        return (string) $card->encode(new JpegEncoder(quality: 86, progressive: true, strip: true));
    }

    /**
     * @param  array{eyebrow: string, headline: string, lines: list<string>, footer: string}  $text
     */
    private function panel(ImageInterface $card, int $left, int $top, int $width, array $text, int $headlineSize, int $lineSize): void
    {
        // DejaVu glyphs average about 0.55 em: how many characters fit on one line.
        $chars = (int) floor($width / ($headlineSize * 0.55));
        $lineChars = (int) floor($width / ($lineSize * 0.55));
        $accent = $this->branding->primary_color ?: '#c8102e';
        $ink = $this->branding->ink_color ?: '#111111';

        $card->text(mb_strtoupper($this->fit($text['eyebrow'], 48)), $left, $top, fn (FontFactory $f) => $f
            ->filename(resource_path('fonts/DejaVuSans-Bold.ttf'))->size(22)->color($accent)->align('left', 'top'));

        $card->text($this->fit($text['headline'], $chars), $left, $top + 44, fn (FontFactory $f) => $f
            ->filename(resource_path('fonts/DejaVuSerif.ttf'))->size($headlineSize)->color($ink)->align('left', 'top'));

        $y = $top + 44 + (int) ($headlineSize * 1.35);
        foreach ($text['lines'] as $line) {
            $card->text($this->fit($line, $lineChars), $left, $y, fn (FontFactory $f) => $f
                ->filename(resource_path('fonts/DejaVuSans.ttf'))->size($lineSize)->color('#4b4b4b')->align('left', 'top'));
            $y += (int) round($lineSize * 1.5);
        }

        $card->text($this->fit($text['footer'], 60), $left, $card->height() - 44, fn (FontFactory $f) => $f
            ->filename(resource_path('fonts/DejaVuSans.ttf'))->size(20)->color('#8a8a8a')->align('left', 'top'));
    }

    private function fit(string $text, int $chars): string
    {
        return mb_strlen($text) > $chars ? rtrim(mb_substr($text, 0, max(1, $chars - 1))).'…' : $text;
    }
}
