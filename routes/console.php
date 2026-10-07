<?php

use App\Models\Export;
use App\Services\Operations\HealthCheck;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase engine: move editions between phases as their dates pass.
Schedule::command('editions:sync-phase')->everyMinute()->withoutOverlapping()->onOneServer();

// Uploads: abort stale multipart uploads, delete unused originals.
Schedule::command('uploads:cleanup')->hourly()->withoutOverlapping()->onOneServer();

// Payments: verify open payments with their gateway, expire unpaid orders.
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Email: deadline / price-increase reminders and abandoned carts (de-duplicated).
Schedule::command('reminders:send')->hourly()->withoutOverlapping()->onOneServer();

// Privacy: due account deletions and expired data exports; retention purges.
Schedule::command('privacy:process')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('privacy:retention')->dailyAt('04:00')->withoutOverlapping()->onOneServer();

// Verification requests past their due date are flagged for a decision.
Schedule::command('verification:expire')->hourly()->onOneServer();

// Sponsor impressions and clicks: Redis → sponsor_stats, once a day.
Schedule::command('sponsors:flush-stats')->dailyAt('00:10')->onOneServer();

// Results scheduled for a moment are published then (if the checklist is complete).
Schedule::command('results:publish-scheduled')->everyMinute()->onOneServer()->withoutOverlapping();

// People's Choice (Phase 22): close finished votes, email the pool when a vote starts, rescan for fraud.
Schedule::command('voting:sync')->everyMinute()->onOneServer()->withoutOverlapping();

// Newsletter campaigns (Phase 24): start the ones whose time has come.
Schedule::command('campaigns:send')->everyMinute()->withoutOverlapping()->onOneServer();

// Analytics (Phase 23): visitor counts and aggregate tables, after midnight in most editions' timezones.
Schedule::command('stats:build')->dailyAt('02:30')->withoutOverlapping()->onOneServer();

// Exports: delete files older than 7 days.
Schedule::command('model:prune', ['--model' => [Export::class]])->daily()->onOneServer();

// SEO: rebuild sitemap.xml nightly.
Schedule::command('sitemap:generate')->dailyAt('03:00')->onOneServer();

// Horizon metrics graphs.
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Backups (Phase 20): database dump to the backup bucket, 30-day cleanup, daily health check.
Schedule::command('backup:clean')->dailyAt('01:00')->onOneServer();
Schedule::command('backup:run', ['--only-db'])->dailyAt('01:30')->withoutOverlapping()->onOneServer();
Schedule::command('backup:monitor')->dailyAt('07:00')->onOneServer();

// /health checks that the scheduler is alive from this heartbeat.
Schedule::call(fn () => Cache::forever(HealthCheck::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp()))
    ->everyMinute()
    ->name('health-heartbeat')
    ->onOneServer();
