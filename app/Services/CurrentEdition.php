<?php

namespace App\Services;

use App\Data\CurrentEditionData;
use App\Models\Edition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves the active edition and its phase, cached until an edition or one of
 * its phase windows changes (model events call forget()).
 */
class CurrentEdition
{
    private const CACHE_KEY = 'current-edition';

    // Safety net only; normal invalidation happens through forget().
    private const TTL_SECONDS = 3600;

    public function get(): ?CurrentEditionData
    {
        // Stored as scalars (wrapped so "no active edition" is cached too).
        /** @var array{edition: array<string, int|string|bool|null>|null} $cached */
        $cached = Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn () => ['edition' => $this->resolve()?->toCache()]);

        return $cached['edition'] === null ? null : CurrentEditionData::fromCache($cached['edition']);
    }

    /**
     * The active edition as a fresh model (not cached), with its phase windows.
     */
    public function model(): ?Edition
    {
        $id = $this->get()?->id;

        return $id === null ? null : Edition::with('phaseWindows')->find($id);
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private function resolve(): ?CurrentEditionData
    {
        $edition = Edition::query()->active()->with('phaseWindows')->first();

        return $edition === null ? null : CurrentEditionData::fromModel($edition, CarbonImmutable::now());
    }
}
