<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Round-trip probe for a queue: records when a worker processed it.
 * Used by `app:queue-check` now and by the /health endpoint in Phase 20.
 */
class QueueHealthCheck implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token)
    {
        //
    }

    public function handle(): void
    {
        $queue = $this->queue ?? 'default';

        Cache::put(self::cacheKey($this->token), now()->toIso8601String(), now()->addHour());

        Log::info('Queue health check processed', ['queue' => $queue, 'token' => $this->token]);
    }

    public static function cacheKey(string $token): string
    {
        return "queue-health:{$token}";
    }
}
