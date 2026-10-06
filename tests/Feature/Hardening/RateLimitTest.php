<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
 * Phase 20: plain throttle:N,M limits count per route. Laravel's default keyed them by
 * user/IP only, so one busy route used up every other route's allowance (seen in the
 * load test as 429s at checkout).
 */

beforeEach(function () {
    Route::middleware(['web', 'throttle:2,1'])->get('/_limit/a', fn () => 'a')->name('test.limit.a');
    Route::middleware(['web', 'throttle:2,1'])->get('/_limit/b', fn () => 'b')->name('test.limit.b');
});

it('gives each throttled route its own counter for guests', function () {
    $this->get('/_limit/a')->assertOk();
    $this->get('/_limit/a')->assertOk();
    $this->get('/_limit/a')->assertTooManyRequests();

    $this->get('/_limit/b')->assertOk();
});

it('gives each throttled route its own counter for signed-in users', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/_limit/a')->assertOk();
    $this->get('/_limit/a')->assertOk();
    $this->get('/_limit/a')->assertTooManyRequests();

    $this->get('/_limit/b')->assertOk();
});

it('still applies named limiters as before', function () {
    Route::middleware(['web', 'throttle:subscribe'])->get('/_limit/named', fn () => 'ok');

    foreach (range(1, 5) as $attempt) {
        $this->get('/_limit/named')->assertOk();
    }
    $this->get('/_limit/named')->assertTooManyRequests();
});
