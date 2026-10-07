<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AmbassadorController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AppealController;
use App\Http\Controllers\Admin\AwardController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CertificateController;
use App\Http\Controllers\Admin\CmsPageController;
use App\Http\Controllers\Admin\ConflictController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DuplicateController;
use App\Http\Controllers\Admin\EditionController;
use App\Http\Controllers\Admin\EditionSponsorController;
use App\Http\Controllers\Admin\EditionStateController;
use App\Http\Controllers\Admin\EditionTimelineController;
use App\Http\Controllers\Admin\EditorImageController;
use App\Http\Controllers\Admin\EmailLogController;
use App\Http\Controllers\Admin\EmailSuppressionController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\EntryController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\FeeTierController;
use App\Http\Controllers\Admin\JudgeController;
use App\Http\Controllers\Admin\JudgingRoundController;
use App\Http\Controllers\Admin\JuryMemberController;
use App\Http\Controllers\Admin\MailSettingsController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PressAssetController;
use App\Http\Controllers\Admin\PressRequestController;
use App\Http\Controllers\Admin\PrivacyRequestController;
use App\Http\Controllers\Admin\PrizeController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\ReferralController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ResultsController;
use App\Http\Controllers\Admin\RoundResultsController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SitemapController;
use App\Http\Controllers\Admin\SponsorController;
use App\Http\Controllers\Admin\StorageController;
use App\Http\Controllers\Admin\TermsVersionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VerificationController;
use App\Http\Controllers\Admin\VoteReviewController;
use App\Http\Controllers\Admin\VotingRoundController;
use Illuminate\Support\Facades\Route;

/*
| Admin routes — loaded from bootstrap/app.php with the `web` middleware,
| the `/admin` prefix and the `admin.` name prefix.
| Middleware: web, auth, verified, admin.area, two-factor.required.
*/

Route::get('/', DashboardController::class)->name('dashboard');

// The signed-in staff member's own account (forms post to Fortify).
Route::get('profile', [ProfileController::class, 'edit'])->name('profile');
Route::get('profile/recovery-codes', [ProfileController::class, 'recoveryCodes'])->middleware('password.confirm')->name('profile.recovery-codes');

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

// Orders, payments and refunds
Route::middleware('can:orders.view')->group(function () {
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('invoices/{invoice}', [OrderController::class, 'invoice'])->name('invoices.download');
});
Route::post('orders/{order}/verify', [OrderController::class, 'verify'])->middleware(['can:orders.verify', 'throttle:20,1'])->name('orders.verify');
Route::post('orders/{order}/refunds', [OrderController::class, 'refund'])->middleware(['can:refunds.issue', 'throttle:20,1'])->name('orders.refund');

// Site settings
Route::middleware('can:settings.view')->prefix('settings')->name('settings.')->group(function () {
    Route::get('general', [SettingsController::class, 'editGeneral'])->name('general');
    Route::put('general', [SettingsController::class, 'updateGeneral'])->middleware('can:settings.update')->name('general.update');
    Route::get('seo', [SettingsController::class, 'editSeo'])->name('seo');
    Route::put('seo', [SettingsController::class, 'updateSeo'])->middleware('can:settings.update')->name('seo.update');
    Route::get('branding', [SettingsController::class, 'editBranding'])->name('branding');
    Route::put('branding', [SettingsController::class, 'updateBranding'])->middleware('can:settings.update')->name('branding.update');
    Route::get('watermark', [SettingsController::class, 'editWatermark'])->name('watermark');
    Route::put('watermark', [SettingsController::class, 'updateWatermark'])->middleware('can:settings.update')->name('watermark.update');
    Route::get('billing', [SettingsController::class, 'editBilling'])->name('billing');
    Route::get('moderation', [SettingsController::class, 'editModeration'])->name('moderation');
    Route::get('privacy', [SettingsController::class, 'editPrivacy'])->name('privacy');
    Route::put('privacy', [SettingsController::class, 'updatePrivacy'])->middleware('can:settings.update')->name('privacy.update');
    Route::get('gallery', [SettingsController::class, 'editGallery'])->name('gallery');
    Route::put('gallery', [SettingsController::class, 'updateGallery'])->middleware('can:settings.update')->name('gallery.update');
    Route::put('moderation', [SettingsController::class, 'updateModeration'])->middleware('can:settings.update')->name('moderation.update');
    Route::put('billing', [SettingsController::class, 'updateBilling'])->middleware('can:settings.update')->name('billing.update');
    Route::get('analytics', [SettingsController::class, 'editAnalytics'])->name('analytics');
    Route::put('analytics', [SettingsController::class, 'updateAnalytics'])->middleware('can:settings.update')->name('analytics.update');
    Route::get('mail', [MailSettingsController::class, 'edit'])->name('mail');
    Route::put('mail', [MailSettingsController::class, 'update'])->middleware('can:settings.update')->name('mail.update');
    Route::post('mail/test', [MailSettingsController::class, 'test'])->middleware(['can:settings.update', 'throttle:5,1'])->name('mail.test');
    Route::get('storage', [StorageController::class, 'show'])->name('storage');
    Route::post('storage/test', [StorageController::class, 'probe'])->middleware(['can:settings.update', 'throttle:10,1'])->name('storage.test');
    Route::get('sitemap', [SitemapController::class, 'show'])->name('sitemap');
    Route::post('sitemap', [SitemapController::class, 'regenerate'])->middleware(['can:settings.update', 'throttle:6,1'])->name('sitemap.regenerate');
});

// Operations: payment kill switches, site banner, health (Phase 20)
// Press: journalists' access requests and the press kit (Phase 21)
Route::middleware('can:press.view')->prefix('press')->name('press.')->group(function () {
    Route::get('requests', [PressRequestController::class, 'index'])->name('requests.index');
    Route::post('requests/{pressRequest}/decision', [PressRequestController::class, 'decide'])->middleware(['can:press.manage', 'throttle:60,1'])->name('requests.decide');
    Route::get('assets', [PressAssetController::class, 'index'])->name('assets.index');
    Route::middleware('can:press.manage')->group(function () {
        Route::get('assets/create', [PressAssetController::class, 'create'])->name('assets.create');
        Route::post('assets', [PressAssetController::class, 'store'])->middleware('throttle:30,1')->name('assets.store');
        Route::get('assets/{asset}/edit', [PressAssetController::class, 'edit'])->name('assets.edit');
        Route::put('assets/{asset}', [PressAssetController::class, 'update'])->middleware('throttle:30,1')->name('assets.update');
        Route::delete('assets/{asset}', [PressAssetController::class, 'destroy'])->name('assets.destroy');
    });
});

Route::middleware('can:operations.view')->group(function () {
    Route::get('operations', [OperationsController::class, 'edit'])->name('operations.edit');
    Route::put('operations/payments', [OperationsController::class, 'updatePayments'])->middleware(['can:operations.payments', 'throttle:20,1'])->name('operations.payments');
    Route::put('operations/banner', [OperationsController::class, 'updateBanner'])->middleware(['can:operations.banner', 'throttle:20,1'])->name('operations.banner');
});

// CMS: pages, posts, FAQs, editor image uploads
Route::middleware('can:cms.view')->group(function () {
    Route::get('pages', [CmsPageController::class, 'index'])->name('pages.index');
    Route::get('posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('faqs', [FaqController::class, 'index'])->name('faqs.index');
});

Route::middleware('can:cms.create')->group(function () {
    Route::get('pages/create', [CmsPageController::class, 'create'])->name('pages.create');
    Route::post('pages', [CmsPageController::class, 'store'])->name('pages.store');
    Route::get('posts/create', [PostController::class, 'create'])->name('posts.create');
    Route::post('posts', [PostController::class, 'store'])->name('posts.store');
    Route::get('faqs/create', [FaqController::class, 'create'])->name('faqs.create');
    Route::post('faqs', [FaqController::class, 'store'])->name('faqs.store');
    Route::post('editor-images', [EditorImageController::class, 'store'])->middleware('throttle:30,1')->name('editor-images.store');
});

Route::middleware('can:cms.update')->group(function () {
    Route::get('pages/{page}/edit', [CmsPageController::class, 'edit'])->name('pages.edit');
    Route::put('pages/{page}', [CmsPageController::class, 'update'])->name('pages.update');
    Route::get('posts/{post}/edit', [PostController::class, 'edit'])->name('posts.edit');
    Route::put('posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::post('faqs/reorder', [FaqController::class, 'reorder'])->name('faqs.reorder');
    Route::get('faqs/{faq}/edit', [FaqController::class, 'edit'])->name('faqs.edit');
    Route::put('faqs/{faq}', [FaqController::class, 'update'])->name('faqs.update');
});

Route::middleware('can:cms.delete')->group(function () {
    Route::delete('pages/{page}', [CmsPageController::class, 'destroy'])->name('pages.destroy');
    Route::delete('posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
    Route::delete('faqs/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');
});

// Versioned terms / privacy / rules
Route::middleware('can:cms.view')->group(function () {
    Route::get('terms', [TermsVersionController::class, 'index'])->name('terms.index');
});
Route::middleware('can:cms.create')->group(function () {
    Route::get('terms/create', [TermsVersionController::class, 'create'])->name('terms.create');
    Route::post('terms', [TermsVersionController::class, 'store'])->name('terms.store');
});
Route::middleware('can:cms.update')->group(function () {
    Route::get('terms/{term}/edit', [TermsVersionController::class, 'edit'])->name('terms.edit');
    Route::put('terms/{term}', [TermsVersionController::class, 'update'])->name('terms.update');
    Route::post('terms/{term}/publish', [TermsVersionController::class, 'publish'])->name('terms.publish');
});
Route::delete('terms/{term}', [TermsVersionController::class, 'destroy'])->middleware('can:cms.delete')->name('terms.destroy');

// Entries and moderation. Moderation actions check entries.moderate / entries.update themselves.
Route::middleware('can:entries.view')->group(function () {
    Route::get('entries', [EntryController::class, 'index'])->name('entries.index');
    Route::post('entries/bulk', [EntryController::class, 'bulk'])->middleware('throttle:30,1')->name('entries.bulk');
    Route::post('entries/export', [EntryController::class, 'export'])->middleware(['can:entries.export', 'throttle:10,1'])->name('entries.export');
    Route::get('entries/{entry}', [EntryController::class, 'show'])->name('entries.show');
    Route::post('entries/{entry}/moderate', [EntryController::class, 'moderate'])->middleware('throttle:60,1')->name('entries.moderate');
    Route::get('duplicates', [DuplicateController::class, 'index'])->name('duplicates.index');

    // Verification of shortlisted entries and appeals (Phase 17); decisions need entries.moderate.
    Route::get('verification', [VerificationController::class, 'index'])->name('verification.index');
    Route::get('verification/{verification}', [VerificationController::class, 'show'])->name('verification.show');
    Route::get('verification/{verification}/files/{upload}', [VerificationController::class, 'download'])->name('verification.download');
    Route::post('verification', [VerificationController::class, 'store'])->middleware('can:entries.moderate')->name('verification.store');
    Route::post('verification/{verification}/decision', [VerificationController::class, 'decide'])->middleware('can:entries.moderate')->name('verification.decide');
    Route::get('appeals', [AppealController::class, 'index'])->name('appeals.index');
    Route::post('appeals/{appeal}/decision', [AppealController::class, 'decide'])->middleware('can:entries.moderate')->name('appeals.decide');
    Route::post('duplicates/{duplicate}/dismiss', [DuplicateController::class, 'dismiss'])->middleware('can:entries.moderate')->name('duplicates.dismiss');
});

// Users
Route::middleware('can:users.view')->group(function () {
    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::put('users/{user}/roles', [UserController::class, 'roles'])->middleware('can:users.assign-roles')->name('users.roles');
    Route::post('users/{user}/block', [UserController::class, 'block'])->middleware('can:users.block')->name('users.block');
    Route::delete('users/{user}/block', [UserController::class, 'unblock'])->middleware('can:users.block')->name('users.unblock');
    Route::post('users/{user}/verification', [UserController::class, 'resendVerification'])->middleware(['can:users.update', 'throttle:6,1'])->name('users.verification');
    Route::post('users/{user}/impersonate', [UserController::class, 'impersonate'])->middleware('can:users.impersonate')->name('users.impersonate');
});

// Finance reports and exports
Route::get('reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
Route::post('reports/export', [ReportController::class, 'export'])->middleware(['can:reports.export', 'throttle:10,1'])->name('reports.export');

// Analytics (Phase 23): dashboards from the nightly aggregates, CSV per section, on-demand rebuild.
Route::get('analytics', [AnalyticsController::class, 'index'])->middleware('can:reports.view')->name('analytics.index');
Route::get('analytics/{edition}/{section}.csv', [AnalyticsController::class, 'csv'])->middleware(['can:reports.export', 'throttle:30,1'])->name('analytics.csv');
Route::post('analytics/{edition}/refresh', [AnalyticsController::class, 'refresh'])->middleware(['can:reports.view', 'throttle:3,1'])->name('analytics.refresh');
Route::get('exports', [ExportController::class, 'index'])->name('exports.index');
Route::get('exports/{export}/download', [ExportController::class, 'download'])->name('exports.download');

// Privacy requests (exports, deletions) and guardian consents
Route::get('privacy', [PrivacyRequestController::class, 'index'])->middleware('can:privacy.view')->name('privacy.index');
Route::post('privacy/{privacyRequest}/cancel', [PrivacyRequestController::class, 'cancel'])->middleware('can:privacy.manage')->name('privacy.cancel');

// Activity log
Route::get('activity', [ActivityController::class, 'index'])->middleware('can:activity.view')->name('activity.index');

// Emails: templates, delivery log, suppression list (emails.* permissions).
Route::prefix('emails')->name('emails.')->group(function () {
    Route::middleware('can:emails.view')->group(function () {
        Route::get('templates', [EmailTemplateController::class, 'index'])->name('templates.index');
        Route::get('templates/{template}', [EmailTemplateController::class, 'edit'])->name('templates.edit');
        Route::post('templates/{template}/preview', [EmailTemplateController::class, 'preview'])->middleware('throttle:120,1')->name('templates.preview');
        Route::get('log', [EmailLogController::class, 'index'])->name('log');
        Route::get('suppressions', [EmailSuppressionController::class, 'index'])->name('suppressions.index');
    });
    Route::middleware('can:emails.update')->group(function () {
        Route::put('templates/{template}', [EmailTemplateController::class, 'update'])->name('templates.update');
        Route::post('templates/{template}/test', [EmailTemplateController::class, 'test'])->middleware('throttle:10,1')->name('templates.test');
        Route::post('templates/{template}/reset', [EmailTemplateController::class, 'reset'])->name('templates.reset');
        Route::post('suppressions', [EmailSuppressionController::class, 'store'])->name('suppressions.store');
        Route::delete('suppressions/{suppression}', [EmailSuppressionController::class, 'destroy'])->name('suppressions.destroy');
    });
});

// Contact form inbox
Route::middleware('can:cms.view')->group(function () {
    Route::get('contact-messages', [ContactMessageController::class, 'index'])->name('contact-messages.index');
    Route::get('contact-messages/{contactMessage}', [ContactMessageController::class, 'show'])->name('contact-messages.show');
    Route::post('contact-messages/{contactMessage}/handled', [ContactMessageController::class, 'toggleHandled'])->middleware('can:cms.update')->name('contact-messages.handled');
});

// Public jury profiles of an edition (judging.* permissions).
Route::prefix('editions/{edition}')->name('editions.')->scopeBindings()->group(function () {
    Route::get('jury', [JuryMemberController::class, 'index'])->middleware('can:judging.view')->name('jury.index');
    Route::get('jury/create', [JuryMemberController::class, 'create'])->middleware('can:judging.manage')->name('jury.create');
    Route::post('jury', [JuryMemberController::class, 'store'])->middleware('can:judging.manage')->name('jury.store');
    Route::post('jury/reorder', [JuryMemberController::class, 'reorder'])->middleware('can:judging.manage')->name('jury.reorder');
    Route::get('jury/{juryMember}/edit', [JuryMemberController::class, 'edit'])->middleware('can:judging.manage')->name('jury.edit');
    Route::put('jury/{juryMember}', [JuryMemberController::class, 'update'])->middleware('can:judging.manage')->name('jury.update');
    Route::delete('jury/{juryMember}', [JuryMemberController::class, 'destroy'])->middleware('can:judging.manage')->name('jury.destroy');
});

// Judging setup (Phase 15): judge logins, rounds + assignments, conflicts of interest.
Route::prefix('editions/{edition}')->name('editions.')->scopeBindings()->group(function () {
    Route::middleware('can:judging.view')->group(function () {
        Route::get('judges', [JudgeController::class, 'index'])->name('judges.index');
        Route::get('rounds', [JudgingRoundController::class, 'index'])->name('rounds.index');
        Route::get('rounds/create', [JudgingRoundController::class, 'create'])->middleware('can:judging.manage')->name('rounds.create');
        Route::get('rounds/{round}', [JudgingRoundController::class, 'show'])->name('rounds.show');
        Route::get('rounds/{round}/results', [RoundResultsController::class, 'show'])->name('rounds.results');
        Route::get('rounds/{round}/results.csv', [RoundResultsController::class, 'csv'])->name('rounds.results.csv');
        Route::get('conflicts', [ConflictController::class, 'index'])->name('conflicts.index');
    });

    Route::middleware('can:judging.manage')->group(function () {
        Route::post('judges', [JudgeController::class, 'store'])->middleware('throttle:30,1')->name('judges.store');
        Route::put('judges/{judge}', [JudgeController::class, 'update'])->name('judges.update');
        Route::delete('judges/{judge}', [JudgeController::class, 'destroy'])->name('judges.destroy');

        Route::post('rounds', [JudgingRoundController::class, 'store'])->name('rounds.store');
        Route::get('rounds/{round}/edit', [JudgingRoundController::class, 'edit'])->name('rounds.edit');
        Route::put('rounds/{round}', [JudgingRoundController::class, 'update'])->name('rounds.update');
        Route::delete('rounds/{round}', [JudgingRoundController::class, 'destroy'])->name('rounds.destroy');
        Route::post('rounds/{round}/assignments', [JudgingRoundController::class, 'generate'])->middleware('throttle:20,1')->name('rounds.generate');
        Route::post('rounds/{round}/status', [JudgingRoundController::class, 'transition'])->name('rounds.transition');
        Route::post('rounds/{round}/results/{entry}/decision', [RoundResultsController::class, 'decide'])->whereNumber('entry')->name('rounds.results.decide');
        Route::post('rounds/{round}/advance', [RoundResultsController::class, 'advance'])->name('rounds.results.advance');

        Route::post('conflicts', [ConflictController::class, 'store'])->name('conflicts.store');
        Route::delete('conflicts/{conflict}', [ConflictController::class, 'destroy'])->name('conflicts.destroy');
    });
});

// Results, awards and certificates (Phase 18): results.view to look, results.manage to change,
// results.publish to lift the embargo.
Route::prefix('editions/{edition}/results')->name('editions.results.')->scopeBindings()->group(function () {
    Route::middleware('can:results.view')->group(function () {
        Route::get('/', [ResultsController::class, 'index'])->name('index');
        Route::get('entries', [ResultsController::class, 'entries'])->name('entries');
        Route::get('awards', [AwardController::class, 'index'])->name('awards');
        Route::get('certificates', [CertificateController::class, 'index'])->name('certificates');
        Route::get('certificates/templates/{type}', [CertificateController::class, 'edit'])->name('certificates.template');
        Route::get('certificates/templates/{type}/preview', [CertificateController::class, 'preview'])->middleware('throttle:30,1')->name('certificates.preview');
        Route::get('certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');
    });

    Route::middleware('can:results.manage')->group(function () {
        Route::post('compute', [ResultsController::class, 'compute'])->name('compute');
        Route::post('entries/{entryResult}/override', [ResultsController::class, 'override'])->name('override');
        Route::post('awards', [AwardController::class, 'store'])->name('awards.store');
        Route::delete('awards/{award}', [AwardController::class, 'destroy'])->name('awards.destroy');
        Route::put('certificates/templates/{type}', [CertificateController::class, 'update'])->name('certificates.template.update');
        Route::post('certificates/generate', [CertificateController::class, 'generate'])->middleware('throttle:6,1')->name('certificates.generate');
    });

    Route::middleware('can:results.publish')->group(function () {
        Route::put('schedule', [ResultsController::class, 'schedule'])->name('schedule');
        Route::post('publish', [ResultsController::class, 'publish'])->middleware('throttle:6,1')->name('publish');
    });
});

// People's Choice public votes (Phase 22): voting.view to look, voting.manage to change;
// giving the prize also needs results.manage (checked in VoteReviewController::award).
Route::prefix('editions/{edition}/voting')->name('editions.voting.')->scopeBindings()->group(function () {
    Route::middleware('can:voting.view')->group(function () {
        Route::get('/', [VotingRoundController::class, 'index'])->name('index');
        Route::get('create', [VotingRoundController::class, 'create'])->middleware('can:voting.manage')->name('create');
        Route::get('{votingRound}', [VotingRoundController::class, 'show'])->name('show');
        Route::get('{votingRound}/edit', [VotingRoundController::class, 'edit'])->middleware('can:voting.manage')->name('edit');
        Route::get('{votingRound}/ranking', [VoteReviewController::class, 'ranking'])->name('ranking');
        Route::get('{votingRound}/review', [VoteReviewController::class, 'review'])->name('review');
    });

    Route::middleware('can:voting.manage')->group(function () {
        Route::post('/', [VotingRoundController::class, 'store'])->name('store');
        Route::put('{votingRound}', [VotingRoundController::class, 'update'])->name('update');
        Route::delete('{votingRound}', [VotingRoundController::class, 'destroy'])->name('destroy');
        Route::post('{votingRound}/open', [VotingRoundController::class, 'open'])->middleware('throttle:10,1')->name('open');
        Route::post('{votingRound}/close', [VotingRoundController::class, 'close'])->name('close');
        Route::put('{votingRound}/pool', [VotingRoundController::class, 'pool'])->name('pool');
        Route::post('{votingRound}/votes/void', [VoteReviewController::class, 'void'])->name('votes.void');
        Route::post('{votingRound}/votes/restore', [VoteReviewController::class, 'restore'])->name('votes.restore');
        Route::post('{votingRound}/votes/keep', [VoteReviewController::class, 'keep'])->name('votes.keep');
        Route::post('{votingRound}/scan', [VoteReviewController::class, 'scan'])->middleware('throttle:10,1')->name('scan');
        Route::post('{votingRound}/award', [VoteReviewController::class, 'award'])->name('award');
    });
});

// Marketing (Phase 24): newsletter campaigns, referrals, ambassadors. marketing.view to look, marketing.manage to change.
Route::middleware('can:marketing.view')->group(function () {
    Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
    Route::get('campaigns/create', [CampaignController::class, 'create'])->middleware('can:marketing.manage')->name('campaigns.create');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->whereNumber('campaign')->name('campaigns.show');
    Route::get('referrals', [ReferralController::class, 'index'])->name('referrals.index');
    Route::get('ambassadors', [AmbassadorController::class, 'index'])->name('ambassadors.index');

    Route::middleware('can:marketing.manage')->group(function () {
        Route::post('campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
        Route::get('campaigns/{campaign}/edit', [CampaignController::class, 'edit'])->name('campaigns.edit');
        Route::put('campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
        Route::delete('campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');
        Route::post('campaigns/{campaign}/test', [CampaignController::class, 'test'])->middleware('throttle:10,1')->name('campaigns.test');
        Route::post('campaigns/{campaign}/schedule', [CampaignController::class, 'schedule'])->middleware('throttle:10,1')->name('campaigns.schedule');
        Route::post('campaigns/{campaign}/cancel', [CampaignController::class, 'cancel'])->name('campaigns.cancel');
        Route::put('referrals/settings', [ReferralController::class, 'settings'])->name('referrals.settings');
        Route::get('ambassadors/create', [AmbassadorController::class, 'create'])->name('ambassadors.create');
        Route::post('ambassadors', [AmbassadorController::class, 'store'])->name('ambassadors.store');
        Route::get('ambassadors/{ambassador}/edit', [AmbassadorController::class, 'edit'])->name('ambassadors.edit');
        Route::put('ambassadors/{ambassador}', [AmbassadorController::class, 'update'])->name('ambassadors.update');
        Route::delete('ambassadors/{ambassador}', [AmbassadorController::class, 'destroy'])->name('ambassadors.destroy');
    });
});

// Sponsors (Phase 19): sponsors.view to look, create/update/delete to change.
Route::middleware('can:sponsors.view')->group(function () {
    Route::get('sponsors', [SponsorController::class, 'index'])->name('sponsors.index');
    Route::get('sponsors/create', [SponsorController::class, 'create'])->middleware('can:sponsors.create')->name('sponsors.create');
    Route::post('sponsors', [SponsorController::class, 'store'])->middleware('can:sponsors.create')->name('sponsors.store');
    Route::get('sponsors/{sponsor}/edit', [SponsorController::class, 'edit'])->name('sponsors.edit');
    Route::put('sponsors/{sponsor}', [SponsorController::class, 'update'])->middleware('can:sponsors.update')->name('sponsors.update');
    Route::delete('sponsors/{sponsor}', [SponsorController::class, 'destroy'])->middleware('can:sponsors.delete')->name('sponsors.destroy');
    Route::post('sponsors/{sponsor}/viewers', [SponsorController::class, 'invite'])->middleware(['can:sponsors.update', 'throttle:20,1'])->name('sponsors.viewers.store');
    Route::delete('sponsors/{sponsor}/viewers/{user}', [SponsorController::class, 'revoke'])->middleware('can:sponsors.update')->name('sponsors.viewers.destroy');
    Route::get('sponsors/{sponsor}/report', [SponsorController::class, 'report'])->name('sponsors.report');
    Route::get('sponsors/{sponsor}/report/{edition}.pdf', [SponsorController::class, 'pdf'])->middleware('throttle:20,1')->name('sponsors.report.pdf');

    Route::prefix('editions/{edition}')->name('editions.')->scopeBindings()->group(function () {
        Route::get('sponsors', [EditionSponsorController::class, 'index'])->name('sponsors.index');

        Route::middleware('can:sponsors.update')->group(function () {
            Route::post('sponsors', [EditionSponsorController::class, 'store'])->name('sponsors.store');
            Route::put('sponsors/{sponsorAssignment}', [EditionSponsorController::class, 'update'])->name('sponsors.update');
            Route::delete('sponsors/{sponsorAssignment}', [EditionSponsorController::class, 'destroy'])->name('sponsors.destroy');
            Route::post('sponsor-tiers', [EditionSponsorController::class, 'storeTier'])->name('sponsor-tiers.store');
            Route::put('sponsor-tiers/{sponsorTier}', [EditionSponsorController::class, 'updateTier'])->name('sponsor-tiers.update');
            Route::delete('sponsor-tiers/{sponsorTier}', [EditionSponsorController::class, 'destroyTier'])->name('sponsor-tiers.destroy');
        });
    });
});

// Prize payouts (finance): payouts.view to see, payouts.manage to reveal details and update.
Route::get('payouts', [PayoutController::class, 'index'])->middleware('can:payouts.view')->name('payouts.index');
Route::get('payouts/{payout}', [PayoutController::class, 'show'])->middleware('can:payouts.manage')->name('payouts.show');
Route::put('payouts/{payout}', [PayoutController::class, 'update'])->middleware('can:payouts.manage')->name('payouts.update');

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

    // Entry fees (price periods) — part of editing the edition.
    Route::get('fees', [FeeTierController::class, 'edit'])->middleware('can:editions.view')->name('fees.edit');
    Route::put('fees', [FeeTierController::class, 'update'])->middleware('can:editions.update')->name('fees.update');

    // Coupons
    Route::get('coupons', [CouponController::class, 'index'])->middleware('can:coupons.view')->name('coupons.index');
    Route::get('coupons/create', [CouponController::class, 'create'])->middleware('can:coupons.create')->name('coupons.create');
    Route::post('coupons', [CouponController::class, 'store'])->middleware('can:coupons.create')->name('coupons.store');
    Route::get('coupons/bulk', [CouponController::class, 'bulk'])->middleware('can:coupons.create')->name('coupons.bulk');
    Route::post('coupons/bulk', [CouponController::class, 'bulkStore'])->middleware('can:coupons.create')->name('coupons.bulk.store');
    Route::get('coupons/export', [CouponController::class, 'export'])->middleware('can:coupons.view')->name('coupons.export');
    Route::get('coupons/{coupon}', [CouponController::class, 'show'])->middleware('can:coupons.view')->name('coupons.show');
    Route::get('coupons/{coupon}/edit', [CouponController::class, 'edit'])->middleware('can:coupons.update')->name('coupons.edit');
    Route::put('coupons/{coupon}', [CouponController::class, 'update'])->middleware('can:coupons.update')->name('coupons.update');
    Route::delete('coupons/{coupon}', [CouponController::class, 'destroy'])->middleware('can:coupons.delete')->name('coupons.destroy');
});
