<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;

/*
 * Real concurrency: several PHP processes take invoice numbers from the test
 * database at the same time. No RefreshDatabase here — the processes must see
 * committed rows and real row locks.
 */

beforeEach(function () {
    if (! Schema::hasTable('invoice_sequences')) {
        Artisan::call('migrate', ['--force' => true]);
    }
    DB::table('invoice_sequences')->where('prefix', 'INV-2999')->delete();
});

afterEach(function () {
    DB::table('invoice_sequences')->where('prefix', 'INV-2999')->delete();
});

it('hands out gap-free, unique invoice numbers to parallel processes', function () {
    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => config('database.default'),
        'DB_DATABASE' => config('database.connections.'.config('database.default').'.database'),
        'CACHE_STORE' => 'array',
    ];
    $script = base_path('tests/Integration/fixtures/allocate-invoice-numbers.php');

    $processes = collect(range(1, 4))->map(fn () => Process::env($env)->timeout(120)->start([PHP_BINARY, $script, '25']));
    $results = $processes->map(fn ($process) => $process->wait());

    // Every process must succeed and print its numbers (no deadlock, no error output).
    $results->each(fn ($result) => expect(json_decode($result->output(), true))->toBeArray()->toHaveCount(25));

    $numbers = $results->flatMap(fn ($result) => json_decode($result->output(), true))->sort()->values()->all();
    $expected = array_map(fn (int $n) => sprintf('INV-2999-%06d', $n), range(1, 100));

    expect($numbers)->toBe($expected);
});
