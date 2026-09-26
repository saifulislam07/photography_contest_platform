<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EditionController;
use App\Http\Controllers\Admin\EditionStateController;
use App\Http\Controllers\Admin\EditionTimelineController;
use App\Http\Controllers\Admin\PrizeController;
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

// Categories and prizes of an edition. Scoped bindings: a category/prize of another edition is a 404.
// Prizes share the categories.* permissions.
Route::prefix('editions/{edition}')->name('editions.')->scopeBindings()->group(function () {
    Route::get('categories', [CategoryController::class, 'index'])->middleware('can:categories.view')->name('categories.index');
    Route::get('categories/create', [CategoryController::class, 'create'])->middleware('can:categories.create')->name('categories.create');
    Route::post('categories', [CategoryController::class, 'store'])->middleware('can:categories.create')->name('categories.store');
    Route::post('categories/reorder', [CategoryController::class, 'reorder'])->middleware('can:categories.update')->name('categories.reorder');
    Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])->middleware('can:categories.update')->name('categories.edit');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->middleware('can:categories.update')->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->middleware('can:categories.delete')->name('categories.destroy');

    Route::get('prizes', [PrizeController::class, 'index'])->middleware('can:categories.view')->name('prizes.index');
    Route::get('prizes/create', [PrizeController::class, 'create'])->middleware('can:categories.create')->name('prizes.create');
    Route::post('prizes', [PrizeController::class, 'store'])->middleware('can:categories.create')->name('prizes.store');
    Route::get('prizes/{prize}/edit', [PrizeController::class, 'edit'])->middleware('can:categories.update')->name('prizes.edit');
    Route::put('prizes/{prize}', [PrizeController::class, 'update'])->middleware('can:categories.update')->name('prizes.update');
    Route::delete('prizes/{prize}', [PrizeController::class, 'destroy'])->middleware('can:categories.delete')->name('prizes.destroy');
});
