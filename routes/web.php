<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Public/Home'))->name('home');

// Google sign-in (Socialite).
Route::middleware(['guest', 'throttle:10,1'])->prefix('auth/google')->name('auth.google.')->group(function () {
    Route::get('redirect', [GoogleController::class, 'redirect'])->name('redirect');
    Route::get('callback', [GoogleController::class, 'callback'])->name('callback');
});

// Mandatory two-factor setup for staff and judges (Fortify provides the enable/confirm endpoints).
Route::get('user/two-factor-setup', TwoFactorSetupController::class)
    ->middleware(['auth', 'password.confirm'])
    ->name('two-factor.setup');
