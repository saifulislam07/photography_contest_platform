<?php

namespace App\Settings;

use Illuminate\Support\Facades\Storage;
use Spatie\LaravelSettings\Settings;

class SeoSettings extends Settings
{
    /** Appended to page titles, e.g. " — Photo Awards". */
    public string $title_suffix;

    public ?string $default_description;

    /** Path on the public disk. */
    public ?string $default_og_image;

    /** Google Search Console token (content of the google-site-verification meta tag). */
    public ?string $google_site_verification;

    /** Bing Webmaster Tools token (content of the msvalidate.01 meta tag). */
    public ?string $bing_site_verification;

    public static function group(): string
    {
        return 'seo';
    }

    public function defaultOgImageUrl(): ?string
    {
        return $this->default_og_image ? Storage::disk('public')->url($this->default_og_image) : null;
    }
}
