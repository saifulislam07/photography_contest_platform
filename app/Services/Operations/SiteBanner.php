<?php

namespace App\Services\Operations;

use App\Settings\OperationsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * The site-wide banner (Settings → Operations), shared with every page. Cached so a
 * deadline-night page view costs no settings query; forgotten when staff save.
 */
class SiteBanner
{
    private const CACHE_KEY = 'operations:site-banner';

    /**
     * @return array{message: string, level: string, linkUrl: ?string, linkLabel: ?string}|null
     */
    public function current(): ?array
    {
        /** @var array{message: string, level: string, linkUrl: ?string, linkLabel: ?string, endsAt: ?string}|null $banner */
        $banner = Cache::rememberForever(self::CACHE_KEY, function () {
            $settings = app(OperationsSettings::class);

            return $settings->banner_enabled && filled($settings->banner_message) ? [
                'message' => (string) $settings->banner_message,
                'level' => $settings->banner_level,
                'linkUrl' => $settings->banner_link_url,
                'linkLabel' => $settings->banner_link_label,
                'endsAt' => $settings->banner_ends_at,
            ] : null;
        });

        if ($banner === null || ($banner['endsAt'] !== null && CarbonImmutable::parse($banner['endsAt'])->isPast())) {
            return null;
        }

        unset($banner['endsAt']);

        return $banner;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
