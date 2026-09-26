<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public string $site_name;

    public ?string $tagline;

    public string $support_email;

    public ?string $press_email;

    /**
     * network => URL (see SOCIAL_NETWORKS). Keep the value type simple:
     * laravel-settings derives a cast from this docblock.
     *
     * @var array<string, string>
     */
    public array $social_links;

    public const SOCIAL_NETWORKS = [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'x' => 'X (Twitter)',
        'youtube' => 'YouTube',
        'linkedin' => 'LinkedIn',
    ];

    public static function group(): string
    {
        return 'general';
    }

    /**
     * Only networks with a URL, in the canonical order.
     *
     * @return array<string, string>
     */
    public function socialLinks(): array
    {
        return array_filter(
            array_intersect_key(array_merge(array_fill_keys(array_keys(self::SOCIAL_NETWORKS), null), $this->social_links), self::SOCIAL_NETWORKS),
            fn ($url) => filled($url),
        );
    }
}
