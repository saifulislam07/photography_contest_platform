<?php

namespace App\Data;

/**
 * Everything the <head> needs for one response. Rendered server-side in the
 * Blade root (for crawlers) and by the Vue <Seo> component (for client-side
 * navigation), using the same `data-inertia` keys so Inertia swaps them cleanly.
 */
final readonly class SeoData
{
    /**
     * @param  array<string, string>  $alternates  hreflang => URL
     */
    public function __construct(
        public string $title,
        public ?string $description,
        public string $canonical,
        public ?string $image,
        public string $type,
        public string $robots,
        public string $locale,
        public string $siteName,
        public array $alternates = [],
        public ?string $publishedTime = null,
    ) {
        //
    }

    public function twitterCard(): string
    {
        return $this->image ? 'summary_large_image' : 'summary';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'canonical' => $this->canonical,
            'image' => $this->image,
            'type' => $this->type,
            'robots' => $this->robots,
            'locale' => $this->locale,
            'siteName' => $this->siteName,
            'twitterCard' => $this->twitterCard(),
            'alternates' => $this->alternates,
            'publishedTime' => $this->publishedTime,
        ];
    }
}
