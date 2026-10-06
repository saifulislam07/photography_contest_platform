<?php

namespace App\Services\Gallery;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache for the winners gallery data. flush() bumps a version number so every gallery
 * key goes stale at once — after publishing, an award or result change, moderation, or a
 * photographer hiding their name (that must show quickly).
 */
class GalleryCache
{
    private const VERSION_KEY = 'gallery:version';

    private const TTL_SECONDS = 600;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, Closure $callback): mixed
    {
        return Cache::remember('gallery:'.$this->version().":{$key}", self::TTL_SECONDS, $callback);
    }

    /**
     * Changes on every flush; in-memory memos key on it too.
     */
    public function version(): int
    {
        // 0 until the first flush (increment() starts a missing key at 1).
        return (int) Cache::get(self::VERSION_KEY, 0);
    }

    public function flush(): void
    {
        // Atomic, and cheap when results are recomputed in bulk.
        Cache::increment(self::VERSION_KEY);
    }
}
