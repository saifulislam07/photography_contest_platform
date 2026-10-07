<?php

use App\Http\Controllers\Account\AppealController;
use App\Http\Controllers\Account\CartController;
use App\Http\Controllers\Account\CertificateController;
use App\Http\Controllers\Account\CheckoutController;
use App\Http\Controllers\Account\DashboardController;
use App\Http\Controllers\Account\EntryController;
use App\Http\Controllers\Account\InvoiceController;
use App\Http\Controllers\Account\MarketingController;
use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\PayoutController;
use App\Http\Controllers\Account\PrivacyController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\ResultsController;
use App\Http\Controllers\Account\SettingsController;
use App\Http\Controllers\Account\TermsAcceptanceController;
use App\Http\Controllers\Account\VerificationController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\TwoFactorSetupController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\GuardianConsentController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MailWebhookController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\Payments\FakeGatewayController;
use App\Http\Controllers\Payments\GatewayCallbackController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\CookieConsentController;
use App\Http\Controllers\Site\EmailUnsubscribeController;
use App\Http\Controllers\Site\LegalController;
use App\Http\Controllers\Site\PressController;
use App\Http\Controllers\Site\PublicPagesController;
use App\Http\Controllers\Site\ReferralController;
use App\Http\Controllers\Site\SponsorTrackingController;
use App\Http\Controllers\Site\SubscriptionController;
use App\Http\Controllers\Site\VotingController;
use App\Http\Controllers\Site\WinnersController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

// Public website
Route::get('/', [PublicPagesController::class, 'home'])->name('home');
Route::get('categories', [PublicPagesController::class, 'categories'])->name('categories.index');
Route::get('categories/{slug}', [PublicPagesController::class, 'category'])->name('categories.show');
Route::get('prizes', [PublicPagesController::class, 'prizes'])->name('prizes');
Route::get('jury', [PublicPagesController::class, 'jury'])->name('jury');
Route::get('fees-and-deadlines', [PublicPagesController::class, 'fees'])->name('fees');
Route::get('faq', [PublicPagesController::class, 'faq'])->name('faq');
Route::get('sponsors', [PublicPagesController::class, 'sponsors'])->name('sponsors');

// Winners gallery and archive (Phase 21): published editions only.
Route::get('winners', [WinnersController::class, 'latest'])->name('winners');
Route::get('archive', [WinnersController::class, 'archive'])->name('winners.archive');
Route::prefix('winners/{year}')->whereNumber('year')->group(function () {
    Route::get('/', [WinnersController::class, 'edition'])->name('winners.edition');
    Route::get('entry/{code}', [WinnersController::class, 'entry'])->where('code', '[A-Za-z0-9-]{4,20}')->name('winners.entry');
    Route::get('{category}', [WinnersController::class, 'category'])->where('category', '[a-z0-9-]+')->name('winners.category');
});
Route::get('og/winners/{year}/{code}.jpg', [WinnersController::class, 'ogImage'])
    ->whereNumber('year')->where('code', '[A-Za-z0-9-]{4,20}')->middleware('throttle:120,1')->name('og.winner');

// People's Choice public voting (Phase 22): votes count once confirmed from the emailed link.
Route::get('vote', [VotingController::class, 'current'])->name('voting');
Route::get('vote/confirm/{token}', [VotingController::class, 'confirmPage'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('voting.confirm');
Route::post('vote/confirm/{token}', [VotingController::class, 'confirm'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1')->name('voting.confirm.store');
Route::get('vote/{round}', [VotingController::class, 'round'])->name('voting.round');
Route::get('vote/{round}/{code}', [VotingController::class, 'entry'])->where('code', '[A-Za-z0-9-]{4,20}')->name('voting.entry');
Route::post('vote/{round}/{code}', [VotingController::class, 'vote'])->where('code', '[A-Za-z0-9-]{4,20}')
    ->middleware(['throttle:votes', 'turnstile'])->name('voting.vote');

// Referral links and ambassador pages (Phase 24).
Route::get('r/{code}', [ReferralController::class, 'friend'])->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:30,1')->name('referrals.link');
Route::get('a/{code}', [ReferralController::class, 'ambassador'])->where('code', '[A-Za-z0-9-]{3,40}')->name('ambassadors.show');

// Press area (Phase 21): downloads need an approved request, then short-lived signed links.
Route::get('press', [PressController::class, 'show'])->name('press');
Route::post('press/requests', [PressController::class, 'requestAccess'])->middleware(['throttle:5,1', 'turnstile'])->name('press.request');
Route::get('press/access/{pressRequest}', [PressController::class, 'access'])->middleware(['signed', 'throttle:20,1'])->name('press.access');
Route::post('press/leave', [PressController::class, 'leave'])->middleware('throttle:20,1')->name('press.leave');
Route::get('press/download/{pressRequest}/{type}/{id}', [PressController::class, 'download'])
    ->whereIn('type', ['asset', 'image'])->whereNumber('id')->middleware(['signed', 'throttle:60,1'])->name('press.download');

// Sponsor exposure (Phase 19): outbound clicks and the strips' impression beacon — counts only.
Route::get('go/s/{sponsor}/{placement}', [SponsorTrackingController::class, 'click'])->middleware('throttle:60,1')->name('sponsors.go');
Route::post('go/i', [SponsorTrackingController::class, 'impressions'])->middleware('throttle:120,1')->name('sponsors.impressions');

// Public certificate check (the QR code on every certificate points here).
Route::get('verify/{code}', CertificateVerificationController::class)->where('code', '[A-Za-z0-9]{6,16}')->middleware('throttle:30,1')->name('certificates.verify');

Route::get('contact', [ContactController::class, 'show'])->name('contact');
Route::post('contact', [ContactController::class, 'store'])->middleware(['throttle:contact', 'turnstile'])->name('contact.store');

// Notify-me list and newsletter (double opt-in)
Route::post('notify', [SubscriptionController::class, 'requestNotify'])->middleware(['throttle:subscribe', 'turnstile'])->name('notify.store');
Route::get('notify/confirm/{token}', [SubscriptionController::class, 'confirmNotify'])->middleware('throttle:20,1')->name('notify.confirm');
Route::post('newsletter', [SubscriptionController::class, 'subscribeNewsletter'])->middleware(['throttle:subscribe', 'turnstile'])->name('newsletter.store');
Route::get('newsletter/confirm/{token}', [SubscriptionController::class, 'confirmNewsletter'])->middleware('throttle:20,1')->name('newsletter.confirm');
Route::get('newsletter/unsubscribe/{subscriber}', [SubscriptionController::class, 'showUnsubscribe'])->middleware('signed')->name('newsletter.unsubscribe');
Route::post('newsletter/unsubscribe/{subscriber}', [SubscriptionController::class, 'unsubscribe'])->middleware('signed')->name('newsletter.unsubscribe.store');

// Cookie banner choice
Route::post('cookie-consent', [CookieConsentController::class, 'store'])->middleware('throttle:30,1')->name('cookie-consent.store');

// Guardian confirms a minor's entry from the emailed link (no account needed).
Route::get('guardian-consent/{token}', [GuardianConsentController::class, 'show'])->middleware('throttle:30,1')->name('guardian-consent.show');
Route::post('guardian-consent/{token}', [GuardianConsentController::class, 'confirm'])->middleware('throttle:10,1')->name('guardian-consent.confirm');

// Staff impersonating a user: back to their own account (see App\Services\Impersonation).
Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])->middleware('auth')->name('impersonation.stop');

// One-click unsubscribe per email category (signed links, CSRF-exempt for RFC 8058 POSTs).
Route::get('email/unsubscribe/{category}', [EmailUnsubscribeController::class, 'show'])->middleware('signed')->name('email.unsubscribe');
Route::post('email/unsubscribe/{category}', [EmailUnsubscribeController::class, 'store'])->middleware(['signed', 'throttle:30,1'])->name('email.unsubscribe.store');

// Bounce / spam-complaint webhooks from the mail provider (CSRF-exempt, authenticated by MAIL_WEBHOOK_SECRET).
Route::post('webhooks/mail/postmark', [MailWebhookController::class, 'postmark'])->middleware('throttle:300,1')->name('webhooks.mail.postmark');
Route::post('webhooks/mail/mailgun', [MailWebhookController::class, 'mailgun'])->middleware('throttle:300,1')->name('webhooks.mail.mailgun');

// Versioned legal texts (fall back to the CMS page with the same slug until a version is published).
Route::get('{type}', [LegalController::class, 'show'])->whereIn('type', ['terms', 'privacy', 'rules'])->name('legal.show');
Route::get('{type}/versions/{version}', [LegalController::class, 'version'])
    ->whereIn('type', ['terms', 'privacy', 'rules'])
    ->where('version', '[A-Za-z0-9._-]+')
    ->name('legal.version');

// User panel
Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    // Outside terms.accepted: this is where that middleware sends people.
    Route::get('terms', [TermsAcceptanceController::class, 'show'])->name('terms');
    Route::post('terms', [TermsAcceptanceController::class, 'store'])->name('terms.accept');

    // Staff and judges have their own areas (and profile pages) — see EnsurePhotographerArea.
    Route::middleware(['photographer.area', 'terms.accepted'])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('profile', [ProfileController::class, 'edit'])->name('profile');
        Route::post('profile', [ProfileController::class, 'update'])->middleware('throttle:20,1')->name('profile.update'); // POST: multipart avatar upload
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications');

        // Your data: export and account deletion (Phase 14)
        Route::post('privacy/exports', [PrivacyController::class, 'export'])->middleware('throttle:6,1')->name('privacy.export');
        Route::get('privacy/exports/{privacyRequest}', [PrivacyController::class, 'download'])->name('privacy.download');
        Route::post('privacy/deletion', [PrivacyController::class, 'requestDeletion'])->middleware('throttle:6,1')->name('privacy.deletion');
        Route::delete('privacy/deletion', [PrivacyController::class, 'cancelDeletion'])->name('privacy.deletion.cancel');

        // Entrants under 18: ask a parent or guardian to consent (Phase 14)
        Route::post('guardian-consent', [GuardianConsentController::class, 'request'])->middleware('throttle:6,1')->name('guardian-consent');

        // Entry builder and My Entries
        Route::get('entries', [EntryController::class, 'index'])->name('entries.index');
        Route::get('entries/new', [EntryController::class, 'create'])->name('entries.create');
        Route::post('entries', [EntryController::class, 'store'])->middleware('throttle:30,1')->name('entries.store');
        Route::get('entries/{entry}/edit', [EntryController::class, 'edit'])->name('entries.edit');
        Route::put('entries/{entry}', [EntryController::class, 'update'])->middleware('throttle:60,1')->name('entries.update');
        Route::delete('entries/{entry}', [EntryController::class, 'destroy'])->name('entries.destroy');
        Route::get('entries/uploads/{category}', [EntryController::class, 'available'])->name('entries.available');
        Route::post('entries/{entry}/appeal', [AppealController::class, 'store'])->middleware('throttle:5,1')->name('entries.appeal');

        // Verification of shortlisted entries (Phase 17)
        Route::get('verification/{verification}', [VerificationController::class, 'show'])->name('verification.show');
        Route::post('verification/{verification}', [VerificationController::class, 'submit'])->middleware('throttle:10,1')->name('verification.submit');

        // Cart (pricing: Phase 10, checkout: Phase 11)
        Route::get('cart', [CartController::class, 'show'])->name('cart');
        Route::post('cart/coupon', [CartController::class, 'applyCoupon'])->middleware('throttle:10,1')->name('cart.coupon');
        Route::delete('cart/coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
        Route::put('cart/currency', [CartController::class, 'currency'])->name('cart.currency');
        Route::post('cart/{entry}', [CartController::class, 'store'])->middleware('throttle:60,1')->name('cart.add');

        // Checkout, orders and payments history
        Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout');
        Route::get('payments', [OrderController::class, 'index'])->name('payments');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::get('invoices/{invoice}', InvoiceController::class)->name('invoices.download');
        Route::delete('cart/{entry}', [CartController::class, 'destroy'])->name('cart.remove');

        // Results, certificates and prize payouts (Phase 18) — embargoed until published.
        Route::get('results', ResultsController::class)->name('results');
        Route::get('certificates', [CertificateController::class, 'index'])->name('certificates');
        Route::get('certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');
        Route::get('payouts/{payout}', [PayoutController::class, 'show'])->name('payouts.show');
        Route::put('payouts/{payout}', [PayoutController::class, 'update'])->middleware('throttle:10,1')->name('payouts.update');

        // Invite friends, the ambassador dashboard and share cards (Phase 24).
        Route::get('referrals', [MarketingController::class, 'referrals'])->name('referrals');
        Route::get('ambassador', [MarketingController::class, 'ambassador'])->name('ambassador');
        Route::get('share-cards', [MarketingController::class, 'shareCards'])->name('share-cards');
        Route::get('share-cards/{card}/download', [MarketingController::class, 'download'])->whereNumber('card')->name('share-cards.download');
    });
});

// Direct-to-storage uploads (JSON API for <PhotoUploader>).
Route::middleware(['auth', 'verified'])->prefix('uploads')->name('uploads.')->group(function () {
    Route::middleware('submissions.open')->group(function () {
        Route::post('/', [UploadController::class, 'store'])->middleware('throttle:uploads')->name('store');
        Route::post('{upload}/parts', [UploadController::class, 'signPart'])->middleware('throttle:upload-parts')->name('parts.sign');
        Route::get('{upload}/parts', [UploadController::class, 'listParts'])->middleware('throttle:upload-parts')->name('parts.index');
        Route::post('{upload}/complete', [UploadController::class, 'complete'])->middleware('throttle:uploads')->name('complete');
    });
    // Verification files for shortlisted entries (Phase 17): open after entries close.
    Route::prefix('verification')->name('verification.')->group(function () {
        Route::post('/', [UploadController::class, 'storeVerification'])->middleware('throttle:uploads')->name('store');
        Route::post('{upload}/parts', [UploadController::class, 'signPart'])->middleware('throttle:upload-parts')->name('parts.sign');
        Route::get('{upload}/parts', [UploadController::class, 'listParts'])->middleware('throttle:upload-parts')->name('parts.index');
        Route::post('{upload}/complete', [UploadController::class, 'complete'])->middleware('throttle:uploads')->name('complete');
    });
    // Abort and status polling keep working after entries close.
    Route::delete('{upload}', [UploadController::class, 'destroy'])->middleware('throttle:uploads')->name('destroy');
    Route::get('{upload}', [UploadController::class, 'show'])->middleware('throttle:upload-parts')->name('show');
})->whereUuid('upload');

Route::get('robots.txt', RobotsController::class)->name('robots');

Route::post('locale', LocaleController::class)->middleware('throttle:30,1')->name('locale.update');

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

// Payment gateways: return URLs and notifications. No login or CSRF token is
// assumed (bootstrap/app.php exempts payments/*); every result is verified
// server-side by the gateway driver.
Route::prefix('payments')->name('payments.')->group(function () {
    Route::get('redirect', [CheckoutController::class, 'postRedirect'])->middleware('auth')->name('redirect');
    // Throttled: each valid return makes a verification call to the gateway.
    Route::match(['get', 'post'], '{gateway}/return/{outcome}', [GatewayCallbackController::class, 'return'])
        ->whereIn('outcome', ['success', 'fail', 'cancel'])
        ->middleware('throttle:60,1')
        ->name('return');
    Route::post('{gateway}/webhook', [GatewayCallbackController::class, 'webhook'])->middleware('throttle:120,1')->name('webhook');

    // LOCAL/TESTING ONLY (404 unless the fake gateway is enabled).
    Route::get('fake/{transaction}', [FakeGatewayController::class, 'show'])->name('fake.show');
    Route::post('fake/{transaction}', [FakeGatewayController::class, 'decide'])->middleware('throttle:60,1')->name('fake.decide');
});
