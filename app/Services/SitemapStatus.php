<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Reads public/sitemap.xml (written by `sitemap:generate`) for the admin.
 */
class SitemapStatus
{
    public function __construct(private readonly ?string $path = null)
    {
        //
    }

    public function path(): string
    {
        return $this->path ?? public_path('sitemap.xml');
    }

    public function exists(): bool
    {
        return is_file($this->path());
    }

    public function generatedAt(): ?CarbonImmutable
    {
        return $this->exists() ? CarbonImmutable::createFromTimestampUTC((int) filemtime($this->path())) : null;
    }

    public function urlCount(): int
    {
        return $this->exists() ? substr_count((string) file_get_contents($this->path()), '<url>') : 0;
    }

    /**
     * @return list<string>
     */
    public function sampleUrls(int $limit = 50): array
    {
        if (! $this->exists()) {
            return [];
        }

        preg_match_all('#<loc>([^<]+)</loc>#', (string) file_get_contents($this->path()), $matches);

        return array_slice(array_map(fn ($url) => html_entity_decode($url), $matches[1]), 0, $limit);
    }
}
