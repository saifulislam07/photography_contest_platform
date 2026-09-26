<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Phase engine: move editions between phases as their dates pass.
Schedule::command('editions:sync-phase')->everyMinute()->withoutOverlapping()->onOneServer();

// Horizon metrics graphs.
Schedule::command('horizon:snapshot')->everyFiveMinutes();
