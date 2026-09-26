<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\PublicPagesController;
use App\Http\Controllers\Site\SubscriptionController;
use Illuminate\Support\Facades\Route;

// Public website
Route::get('/', [PublicPagesController::class, 'home'])->name('home');
Route::get('categories', [PublicPagesController::class, 'categories'])->name('categories.index');
Route::get('categories/{slug}', [PublicPagesController::class, 'category'])->name('categories.show');
Route::get('prizes', [PublicPagesController::class, 'prizes'])->name('prizes');
Route::get('jury', [PublicPagesController::class, 'jury'])->name('jury');
Route::get('fees-and-deadlines', [PublicPagesController::class, 'fees'])->name('fees');
Route::get('faq', [PublicPagesController::class, 'faq'])->name('faq');
// Phase 19: Route::get('sponsors', …)->name('sponsors');

Route::get('contact', [ContactController::class, 'show'])->name('contact');
Route::post('contact', [ContactController::class, 'store'])->middleware(['throttle:contact', 'turnstile'])->name('contact.store');

// Notify-me list and newsletter (double opt-in)
Route::post('notify', [SubscriptionController::class, 'requestNotify'])->middleware(['throttle:subscribe', 'turnstile'])->name('notify.store');
Route::get('notify/confirm/{token}', [SubscriptionController::class, 'confirmNotify'])->middleware('throttle:20,1')->name('notify.confirm');
Route::post('newsletter', [SubscriptionController::class, 'subscribeNewsletter'])->middleware(['throttle:subscribe', 'turnstile'])->name('newsletter.store');
Route::get('newsletter/confirm/{token}', [SubscriptionController::class, 'confirmNewsletter'])->middleware('throttle:20,1')->name('newsletter.confirm');
Route::get('newsletter/unsubscribe/{subscriber}', [SubscriptionController::class, 'showUnsubscribe'])->middleware('signed')->name('newsletter.unsubscribe');
Route::post('newsletter/unsubscribe/{subscriber}', [SubscriptionController::class, 'unsubscribe'])->middleware('signed')->name('newsletter.unsubscribe.store');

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
