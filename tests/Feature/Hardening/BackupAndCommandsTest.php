<?php

require_once __DIR__.'/../Operations/OperationsTestSupport.php';

use App\Console\Commands\BackupRestoreTest;
use App\Console\Commands\PrepareLoadTest;
use App\Enums\Role;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Hash;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;

/*
 * Phase 20: backup configuration and schedule, the restore rehearsal's guard rails and
 * the load-test account command.
 */

it('backs the database up daily to the backup bucket and keeps 30 days', function () {
    expect(config('backup.backup.destination.disks'))->toBe(['s3_backups'])
        ->and(config('filesystems.disks.s3_backups.driver'))->toBe('s3')
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(30)
        ->and(config('backup.cleanup.default_strategy.keep_daily_backups_for_days'))->toBe(0)
        ->and(config('backup.monitor_backups.0.disks'))->toBe(['s3_backups'])
        ->and(config('database.connections.mysql.dump.use_single_transaction'))->toBeTrue();

    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command)->implode("\n");

    expect($commands)->toContain('backup:run --only-db')->toContain('backup:clean')->toContain('backup:monitor');
});

it('only announces backup problems', function () {
    $channels = config('backup.notifications.notifications');

    expect($channels[BackupHasFailedNotification::class])->toContain('mail')
        ->and($channels[UnhealthyBackupWasFoundNotification::class])->toContain('mail')
        ->and($channels[BackupWasSuccessfulNotification::class])->toBe([]);
});

it('never restores into the live database', function () {
    $live = config('database.connections.mysql.database');

    $this->artisan('backup:restore-test', ['--database' => $live])
        ->expectsOutputToContain('Refusing to restore')
        ->assertFailed();

    $this->artisan('backup:restore-test', ['--database' => 'bad-name; drop'])->assertFailed();
});

it('fails clearly when there is no backup to restore', function () {
    config(['backup.backup.destination.disks' => ['local'], 'backup.backup.name' => 'no-backups-here']);

    $this->artisan('backup:restore-test')
        ->expectsOutputToContain('No backup found')
        ->assertFailed();

    expect(cache(BackupRestoreTest::RESULT_CACHE_KEY))->toMatchArray(['ok' => false]);
});

it('creates verified load-test photographers outside production only', function () {
    $this->artisan('loadtest:prepare', ['--users' => 3, '--password' => 'load-test-password'])->assertSuccessful();

    $user = User::query()->where('email', 'loadtest-2@'.PrepareLoadTest::EMAIL_DOMAIN)->sole();
    expect(User::query()->where('email', 'like', '%@'.PrepareLoadTest::EMAIL_DOMAIN)->count())->toBe(3)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasRole(Role::Photographer->value))->toBeTrue()
        ->and($user->profile->date_of_birth->age)->toBeGreaterThanOrEqual(18)
        ->and(Hash::check('load-test-password', $user->password))->toBeTrue();

    // Running it again keeps the same accounts.
    $this->artisan('loadtest:prepare', ['--users' => 3, '--password' => 'load-test-password'])->assertSuccessful();
    expect(User::query()->where('email', 'like', '%@'.PrepareLoadTest::EMAIL_DOMAIN)->count())->toBe(3);

    // Their paid orders (with an invoice) go too.
    $order = paidOrderFor($user, emailEdition(now()->addDays(20)->toDateTimeString()));
    Invoice::query()->forceCreate(['order_id' => $order->id, 'number' => 'INV-LT-1', 'type' => 'invoice', 'currency' => 'BDT', 'amount' => $order->total, 'issued_at' => now()]);

    $this->artisan('loadtest:prepare', ['--remove' => true])->assertSuccessful();
    expect(Order::query()->whereKey($order->id)->exists())->toBeFalse();
    expect(User::query()->where('email', 'like', '%@'.PrepareLoadTest::EMAIL_DOMAIN)->count())->toBe(0);

    $this->artisan('loadtest:prepare', ['--password' => 'short'])->assertFailed();

    app()->detectEnvironment(fn () => 'production');
    $this->artisan('loadtest:prepare', ['--users' => 1, '--password' => 'load-test-password'])->assertFailed();
    expect(User::query()->where('email', 'like', '%@'.PrepareLoadTest::EMAIL_DOMAIN)->count())->toBe(0);
});
