<?php

namespace App\Services;

use App\Models\Page;
use Illuminate\Support\Facades\Cache;

/**
 * Cached navigation built from CMS pages (per locale, as plain arrays).
 * Page model events call forget().
 */
class CmsNavigation
{
    private const TTL_SECONDS = 3600;

    /**
     * @return list<array{title: string, url: string}>
     */
    public function footerPages(): array
    {
        $locale = app()->getLocale();

        return Cache::remember($this->key($locale), self::TTL_SECONDS, fn () => Page::query()
            ->published()
            ->where('show_in_footer', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Page $page) => ['title' => $page->getTranslation('title', $locale), 'url' => $page->url()])
            ->values()
            ->all());
    }

    public function forget(): void
    {
        foreach (array_keys(config('contest.locales')) as $locale) {
            Cache::forget($this->key($locale));
        }
    }

    private function key(string $locale): string
    {
        return "cms-footer-pages:{$locale}";
    }
}
