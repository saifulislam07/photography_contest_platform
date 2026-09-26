<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RobotsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Public/Home'))->name('home');

Route::get('robots.txt', RobotsController::class)->name('robots');

Route::post('locale', LocaleController::class)->name('locale.update');

// Blog / news
Route::get('blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('blog/{slug}', [BlogController::class, 'show'])->name('blog.show');

// Google sign-in (Socialite).
Route::middleware(['guest', 'throttle:10,1'])->prefix('auth/google')->name('auth.google.')->group(function () {
    Route::get('redirect', [GoogleController::class, 'redirect'])->name('redirect');
    Route::get('callback', [GoogleController::class, 'callback'])->name('callback');
});

// Mandatory two-factor setup for staff and judges (Fortify provides the enable/confirm endpoints).
Route::get('user/two-factor-setup', TwoFactorSetupController::class)
    ->middleware(['auth', 'password.confirm'])
    ->name('two-factor.setup');

// CMS pages (/about, /terms …). The fallback runs only when no other route matched.
Route::fallback([PageController::class, 'show'])->name('pages.show');
