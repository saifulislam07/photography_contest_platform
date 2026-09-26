<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EditionController;
use App\Http\Controllers\Admin\EditionStateController;
use App\Http\Controllers\Admin\EditionTimelineController;
use Illuminate\Support\Facades\Route;

/*
| Admin routes — loaded from bootstrap/app.php with the `web` middleware,
| the `/admin` prefix and the `admin.` name prefix.
| Middleware: web, auth, verified, admin.area, two-factor.required.
*/

Route::get('/', DashboardController::class)->name('dashboard');

// Editions
Route::middleware('can:editions.view')->group(function () {
    Route::get('editions', [EditionController::class, 'index'])->name('editions.index');
    Route::get('editions/create', [EditionController::class, 'create'])->middleware('can:editions.create')->name('editions.create');
    Route::get('editions/{edition}', [EditionController::class, 'show'])->name('editions.show');
});

Route::post('editions', [EditionController::class, 'store'])->middleware('can:editions.create')->name('editions.store');
Route::post('editions/{edition}/clone', [EditionStateController::class, 'clone'])->middleware('can:editions.create')->name('editions.clone');

Route::middleware('can:editions.update')->group(function () {
    Route::get('editions/{edition}/edit', [EditionController::class, 'edit'])->name('editions.edit');
    Route::put('editions/{edition}', [EditionController::class, 'update'])->name('editions.update');
    Route::get('editions/{edition}/timeline', [EditionTimelineController::class, 'edit'])->name('editions.timeline.edit');
    Route::put('editions/{edition}/timeline', [EditionTimelineController::class, 'update'])->name('editions.timeline.update');
});

Route::delete('editions/{edition}', [EditionController::class, 'destroy'])->middleware('can:editions.delete')->name('editions.destroy');
Route::post('editions/{edition}/activate', [EditionStateController::class, 'activate'])->middleware('can:editions.activate')->name('editions.activate');

Route::middleware('can:editions.force-phase')->group(function () {
    Route::post('editions/{edition}/force-phase', [EditionStateController::class, 'force'])->name('editions.force-phase');
    Route::delete('editions/{edition}/force-phase', [EditionStateController::class, 'clearForce'])->name('editions.clear-phase');
});
