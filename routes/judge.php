<?php

use App\Http\Controllers\Judge\DashboardController;
use App\Http\Controllers\Judge\RoundController;
use Illuminate\Support\Facades\Route;

/*
| Judge routes — loaded from bootstrap/app.php with the `web`, `auth`,
| `verified`, `judge.area` and `two-factor.required` middleware,
| the `/judge` prefix and the `judge.` name prefix.
|
| Only open rounds of the judge's editions and their own assignments are
| reachable (App\Services\Judging\JudgeAccess). Every entry payload goes
| through App\Http\Resources\JudgeEntryResource (blind contract).
*/

Route::get('/', DashboardController::class)->name('dashboard');

Route::prefix('rounds/{round}')->name('rounds.')->middleware('throttle:judge-api')->group(function () {
    Route::get('/', [RoundController::class, 'show'])->name('show');
    Route::get('entries', [RoundController::class, 'entries'])->name('entries');
    Route::put('scores', [RoundController::class, 'scores'])->name('scores');
    Route::put('scores/{assignment}', [RoundController::class, 'score'])->whereNumber('assignment')->name('score');
    Route::put('ranking', [RoundController::class, 'rank'])->name('rank');
    Route::get('summary', [RoundController::class, 'summary'])->name('summary');
    Route::get('chair', [RoundController::class, 'chair'])->name('chair');
    Route::post('conflicts/{assignment}', [RoundController::class, 'conflict'])->whereNumber('assignment')->middleware('throttle:10,1')->name('conflict');
})->whereNumber('round');
