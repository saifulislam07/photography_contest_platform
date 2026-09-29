<?php

use App\Http\Middleware\EnsureAdminArea;
use App\Http\Middleware\EnsureJudgeArea;
use App\Http\Middleware\EnsureNotBlocked;
use App\Http\Middleware\EnsurePhotographerArea;
use App\Http\Middleware\EnsureSponsorArea;
use App\Http\Middleware\EnsureSubmissionsOpen;
use App\Http\Middleware\EnsureTermsAccepted;
use App\Http\Middleware\EnsureTwoFactorCanBeDisabled;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VerifyTurnstile;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', 'auth', 'verified', 'admin.area', 'two-factor.required'])
                ->prefix('admin')
                ->name('admin.')
                ->group(base_path('routes/admin.php'));

            // A sponsor's own contacts: their exposure report only (Phase 19).
            Route::middleware(['web', 'auth', 'verified', 'sponsor.area'])
                ->prefix('sponsor')
                ->name('sponsor.')
                ->group(base_path('routes/sponsor.php'));

            Route::middleware(['web', 'auth', 'verified', 'judge.area', 'two-factor.required'])
                ->prefix('judge')
                ->name('judge.')
                ->group(base_path('routes/judge.php'));

            // Fortify registers its own routes; add bot protection and throttling to them.
            $fortifyExtras = [
                'register.store' => ['throttle:register', 'turnstile'],
                'login.store' => ['turnstile:after-failures'],
                'password.email' => ['throttle:password-email', 'turnstile'],
                // 2FA is mandatory for staff and judges; only photographers may turn it off.
                'two-factor.disable' => [EnsureTwoFactorCanBeDisabled::class],
            ];

            $routes = Route::getRoutes();
            $routes->refreshNameLookups();

            foreach ($fortifyExtras as $name => $middleware) {
                $routes->getByName($name)?->middleware($middleware);
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Gateways post back (return URLs, IPN) without our CSRF token; they are verified server-side.
        // Mail providers post bounce webhooks; mail clients post one-click unsubscribes (signed URL).
        // Sponsor strips report impressions with navigator.sendBeacon (counts only, no session change).
        $middleware->validateCsrfTokens(except: ['payments/*', 'webhooks/mail/*', 'email/unsubscribe/*', 'go/i']);

        // Read by scripts before they load (analytics); holds no secret.
        $middleware->encryptCookies(except: ['cookie_consent']);

        $middleware->web(append: [
            SetLocale::class,
            EnsureNotBlocked::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'admin.area' => EnsureAdminArea::class,
            'sponsor.area' => EnsureSponsorArea::class,
            'judge.area' => EnsureJudgeArea::class,
            'photographer.area' => EnsurePhotographerArea::class,
            'two-factor.required' => RequireTwoFactor::class,
            'turnstile' => VerifyTurnstile::class,
            'terms.accepted' => EnsureTermsAccepted::class,
            'submissions.open' => EnsureSubmissionsOpen::class,
        ]);

        $middleware->redirectUsersTo('/');

        // The title suffix starts with its separator, e.g. " — Photo Awards"; keep the leading space.
        $middleware->trimStrings(except: ['title_suffix']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
