<?php

namespace App\Services;

use App\Data\SeoData;
use App\Settings\GeneralSettings;
use App\Settings\SeoSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Request-scoped SEO state. Controllers describe the page — `seo()->title('About')`
 * — and resolve() fills the gaps from SeoSettings and GeneralSettings.
 */
class SeoManager
{
    private ?string $title = null;

    private ?string $description = null;

    private ?string $image = null;

    private string $type = 'website';

    private ?string $canonical = null;

    private bool $noindex = false;

    private ?string $publishedTime = null;

    /**
     * The manager for the current request. Kept on the request itself so state
     * can never leak between requests (tests, Octane).
     */
    public static function current(?Request $request = null): self
    {
        $request ??= request();

        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, new self);
        }

        return $request->attributes->get(self::class);
    }

    public function title(?string $title): static
    {
        $this->title = filled($title) ? $title : null;

        return $this;
    }

    public function description(?string $description): static
    {
        $this->description = filled($description) ? Str::limit(trim(strip_tags($description)), 300) : null;

        return $this;
    }

    public function image(?string $url): static
    {
        $this->image = $url;

        return $this;
    }

    public function type(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function canonical(string $url): static
    {
        $this->canonical = $url;

        return $this;
    }

    public function noindex(bool $noindex = true): static
    {
        $this->noindex = $noindex;

        return $this;
    }

    public function publishedTime(?string $iso): static
    {
        $this->publishedTime = $iso;

        return $this;
    }

    public function resolve(): SeoData
    {
        $general = app(GeneralSettings::class);
        $seo = app(SeoSettings::class);
        $request = request();

        $siteName = $general->site_name;

        $title = $this->title === null
            ? trim($siteName.($general->tagline ? ' — '.$general->tagline : ''))
            : $this->title.$seo->title_suffix;

        // Never let a staging/local site into search indexes.
        $indexable = app()->isProduction() && ! $this->noindex;

        return new SeoData(
            title: $title,
            description: $this->description ?? $seo->default_description,
            canonical: $this->canonical ?? $request->url(),
            image: $this->image ?? $seo->defaultOgImageUrl(),
            type: $this->type,
            robots: $indexable ? 'index, follow' : 'noindex, nofollow',
            locale: str_replace('-', '_', app()->getLocale()),
            siteName: $siteName,
            alternates: $this->alternates($request->url()),
            publishedTime: $this->publishedTime,
        );
    }

    /**
     * hreflang alternates, ready for when more than one locale is enabled.
     *
     * @return array<string, string>
     */
    private function alternates(string $url): array
    {
        /** @var array<string, string> $locales */
        $locales = config('contest.locales');

        if (count($locales) < 2) {
            return [];
        }

        $alternates = [];

        foreach (array_keys($locales) as $locale) {
            $alternates[$locale] = $url.'?lang='.$locale;
        }

        $alternates['x-default'] = $url;

        return $alternates;
    }
}
