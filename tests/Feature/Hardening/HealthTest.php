<?php

use App\Services\Operations\HealthCheck;
use Illuminate\Support\Facades\Cache;

/*
 * Phase 20: GET /health for uptime monitors.
 */

beforeEach(function () {
    config([
        'operations.health.token' => 'secret-health-token',
        'operations.health.storage' => false,
        'operations.health.horizon' => false,
        'operations.health.scheduler' => false,
        'operations.health.cache_seconds' => 0,
    ]);
});

function fakeHealth(array $checks): void
{
    app()->instance(HealthCheck::class, new class($checks) extends HealthCheck
    {
        public function __construct(private array $fake) {}

        public function run(): array
        {
            $result = ['status' => 'ok', 'checks' => $this->fake, 'checkedAt' => now()->toIso8601ZuluString()];
            foreach ($this->fake as $check) {
                if (! $check['ok']) {
                    $result['status'] = $check['critical'] ? 'down' : ($result['status'] === 'down' ? 'down' : 'degraded');
                }
            }

            return $result;
        }
    });
}

it('answers with the status only, without a session cookie', function () {
    $response = $this->get('/health');

    $response->assertOk()->assertExactJson(['status' => $response->json('status')])
        ->assertHeader('Cache-Control', 'no-store, private');

    expect($response->headers->getCookies())->toBeEmpty();
});

it('shows each check with the token', function () {
    $this->getJson('/health?token=secret-health-token')
        ->assertOk()
        ->assertJsonPath('checks.database.ok', true)
        ->assertJsonPath('checks.database.critical', true)
        ->assertJsonStructure(['status', 'checkedAt', 'checks' => ['database', 'redis', 'queues']]);

    $this->getJson('/health?token=wrong')->assertJsonMissingPath('checks');
    $this->withHeaders(['X-Health-Token' => 'secret-health-token'])->getJson('/health')->assertJsonStructure(['checks']);
});

it('returns 503 when a critical dependency is down and 200 when only degraded', function () {
    fakeHealth(['database' => ['ok' => false, 'critical' => true, 'message' => 'Connection refused']]);
    $this->getJson('/health')->assertStatus(503)->assertExactJson(['status' => 'down']);

    fakeHealth(['queues' => ['ok' => false, 'critical' => false, 'message' => 'Waiting too long: media (900s).']]);
    $this->getJson('/health')->assertOk()->assertExactJson(['status' => 'degraded']);
});

it('reports a missing scheduler heartbeat and a fresh one', function () {
    config(['operations.health.scheduler' => true]);
    $health = app(HealthCheck::class);

    expect($health->run()['checks']['scheduler']['ok'])->toBeFalse();

    Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp());
    expect($health->run()['checks']['scheduler']['ok'])->toBeTrue();

    $this->travel(5)->minutes();
    expect($health->run())->toMatchArray(['status' => 'degraded'])
        ->and($health->run()['checks']['scheduler']['ok'])->toBeFalse();
});

it('reports queues as not measured when they do not run on Redis', function () {
    config(['queue.default' => 'sync']);

    expect(app(HealthCheck::class)->run()['checks']['queues'])->toMatchArray(['ok' => true]);
});
