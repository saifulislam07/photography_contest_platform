<?php

namespace App\Services\Operations;

use App\Services\StorageHealth;
use Carbon\CarbonInterval;
use Illuminate\Queue\RedisQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * Health of the application's dependencies, for GET /health and Settings → Operations.
 *
 * A failing critical check (database, Redis) makes the whole result "down" (HTTP 503);
 * any other failing check makes it "degraded" (HTTP 200) so a slow queue does not take
 * the site out of a load balancer, while the uptime monitor can still alert on it.
 *
 * @phpstan-type Check array{ok: bool, critical: bool, message: string, ms?: int, queues?: array<string, array{pending: int, lagSeconds: int, limitSeconds: int}>}
 */
class HealthCheck
{
    public const SCHEDULER_HEARTBEAT_KEY = 'operations:scheduler-heartbeat';

    private const STORAGE_PROBE_KEY = 'operations:storage-probe';

    /**
     * @return array{status: string, checks: array<string, Check>, checkedAt: string}
     */
    public function run(): array
    {
        $checks = [
            'database' => $this->timed(true, function () {
                DB::select('select 1');

                return 'Connected.';
            }),
            'redis' => $this->timed(true, function () {
                Redis::connection()->command('ping');

                return 'Connected.';
            }),
            'queues' => $this->queues(),
        ];

        if (config('operations.health.storage')) {
            $checks['storage'] = $this->storage();
        }

        if (config('operations.health.horizon')) {
            $checks['horizon'] = $this->horizon();
        }

        if (config('operations.health.scheduler')) {
            $checks['scheduler'] = $this->scheduler();
        }

        $failing = array_filter($checks, fn (array $check) => ! $check['ok']);

        $status = match (true) {
            collect($failing)->contains(fn (array $check) => $check['critical']) => 'down',
            $failing !== [] => 'degraded',
            default => 'ok',
        };

        return ['status' => $status, 'checks' => $checks, 'checkedAt' => now()->toIso8601ZuluString()];
    }

    /**
     * Pending jobs and the age of the oldest one per queue, against Horizon's wait limits.
     *
     * @return Check
     */
    private function queues(): array
    {
        $connection = (string) config('operations.health.queue_connection');

        if (config('queue.default') !== $connection) {
            return ['ok' => true, 'critical' => false, 'message' => 'Queues run on "'.config('queue.default').'"; lag is not measured.'];
        }

        try {
            $queue = Queue::connection($connection);

            if (! $queue instanceof RedisQueue) {
                return ['ok' => true, 'critical' => false, 'message' => 'Not a Redis queue; lag is not measured.'];
            }

            $now = now()->getTimestamp();
            $queues = [];
            $slow = [];

            foreach ((array) config('operations.health.queues') as $name) {
                $oldest = $queue->creationTimeOfOldestPendingJob($name);
                $lag = $oldest ? max(0, $now - (int) $oldest) : 0;
                $limit = (int) config("horizon.waits.{$connection}:{$name}", 60);

                $queues[(string) $name] = ['pending' => (int) $queue->pendingSize($name), 'lagSeconds' => $lag, 'limitSeconds' => $limit];

                if ($lag > $limit) {
                    $slow[] = "{$name} (oldest job waiting ".self::duration($lag).')';
                }
            }

            return [
                'ok' => $slow === [],
                'critical' => false,
                'message' => $slow === [] ? 'All queues within their wait limits.' : 'Waiting too long: '.implode(', ', $slow).'.',
                'queues' => $queues,
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'critical' => false, 'message' => Str::limit($e->getMessage(), 200)];
        }
    }

    /**
     * A write/read/delete probe on the uploads disk, at most every few minutes.
     *
     * @return Check
     */
    private function storage(): array
    {
        /** @var array{ok: bool, message: string, ms: int} $probe */
        $probe = Cache::remember(
            self::STORAGE_PROBE_KEY,
            (int) config('operations.health.storage_probe_seconds', 300),
            fn () => app(StorageHealth::class)->probe((string) config('uploads.disk')),
        );

        return ['ok' => $probe['ok'], 'critical' => false, 'message' => $probe['message'], 'ms' => $probe['ms']];
    }

    /**
     * @return Check
     */
    private function horizon(): array
    {
        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (Throwable $e) {
            return ['ok' => false, 'critical' => false, 'message' => Str::limit($e->getMessage(), 200)];
        }

        if ($masters === []) {
            return ['ok' => false, 'critical' => false, 'message' => 'Horizon is not running.'];
        }

        $paused = collect($masters)->contains(fn ($master) => ($master->status ?? null) === 'paused');

        return ['ok' => ! $paused, 'critical' => false, 'message' => $paused ? 'Horizon is paused.' : 'Running.'];
    }

    /**
     * @return Check
     */
    private function scheduler(): array
    {
        $beat = Cache::get(self::SCHEDULER_HEARTBEAT_KEY);
        $age = is_numeric($beat) ? now()->getTimestamp() - (int) $beat : null;

        return [
            'ok' => $age !== null && $age <= 180,
            'critical' => false,
            'message' => $age === null ? 'No heartbeat yet: is the cron entry installed?' : "Last run {$age}s ago.",
        ];
    }

    /**
     * "45 s", "1m 15s", "3h 20m", "1w 1d".
     */
    public static function duration(int $seconds): string
    {
        return $seconds < 60
            ? "{$seconds} s"
            : CarbonInterval::seconds($seconds)->cascade()->forHumans(['short' => true, 'parts' => 2]);
    }

    /**
     * @param  callable(): string  $probe
     * @return Check
     */
    private function timed(bool $critical, callable $probe): array
    {
        $started = hrtime(true);

        try {
            $message = $probe();
            $ok = true;
        } catch (Throwable $e) {
            $message = Str::limit($e->getMessage(), 200);
            $ok = false;
        }

        return ['ok' => $ok, 'critical' => $critical, 'message' => $message, 'ms' => (int) round((hrtime(true) - $started) / 1e6)];
    }
}
