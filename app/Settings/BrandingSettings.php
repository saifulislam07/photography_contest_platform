<?php

namespace App\Settings;

use Illuminate\Support\Facades\Storage;
use Spatie\LaravelSettings\Settings;

/**
 * Logo, favicon and brand colours (defaults from docs/design.md). Colours are
 * applied as CSS variables that override the Tailwind theme tokens.
 */
class BrandingSettings extends Settings
{
    /** Path on the public disk. */
    public ?string $logo;

    /** Path on the public disk. */
    public ?string $favicon;

    public string $primary_color;

    public string $primary_dark_color;

    public string $ink_color;

    public static function group(): string
    {
        return 'branding';
    }

    public function logoUrl(): ?string
    {
        return $this->logo ? Storage::disk('public')->url($this->logo) : null;
    }

    public function faviconUrl(): ?string
    {
        return $this->favicon ? Storage::disk('public')->url($this->favicon) : null;
    }

    /**
     * CSS custom properties for the Tailwind theme tokens.
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        return [
            '--color-accent' => $this->primary_color,
            '--color-accent-dark' => $this->primary_dark_color,
            '--color-ink' => $this->ink_color,
        ];
    }
}
