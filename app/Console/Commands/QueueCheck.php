<?php

namespace App\Console\Commands;

use App\Jobs\QueueHealthCheck;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

#[Signature('app:queue-check {queue=media : Queue to probe} {--wait=30 : Seconds to wait for a worker}')]
#[Description('Dispatch a probe job to a queue and wait until a worker processes it')]
class QueueCheck extends Command
{
    public function handle(): int
    {
        $queue = (string) $this->argument('queue');
        $token = (string) Str::uuid();

        QueueHealthCheck::dispatch($token)->onQueue($queue);
        $this->info("Dispatched probe to [{$queue}], waiting for a worker...");

        $deadline = now()->addSeconds((int) $this->option('wait'));

        while (now()->lessThan($deadline)) {
            if ($processedAt = Cache::get(QueueHealthCheck::cacheKey($token))) {
                $this->info("Processed at {$processedAt}.");

                return self::SUCCESS;
            }

            usleep(250_000);
        }

        $this->error("No worker processed the probe on [{$queue}] in time.");

        return self::FAILURE;
    }
}
