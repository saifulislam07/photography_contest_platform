<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/*
 * Phase 20: keeps the route review in docs/security-review.md true as routes are added.
 */

function routeMiddleware(Route $route): array
{
    // The HTTP kernel registers the middleware aliases on the router when it is built.
    app(Kernel::class);

    return Router::gatherRouteMiddleware($route);
}

function hasMiddleware(Route $route, string ...$needles): bool
{
    foreach (routeMiddleware($route) as $middleware) {
        foreach ($needles as $needle) {
            if (str_contains($middleware, $needle)) {
                return true;
            }
        }
    }

    return false;
}

it('rate limits or signs every state-changing route open to guests', function () {
    // Reviewed exceptions (docs/security-review.md): Laravel's signed local-disk upload URL.
    $reviewed = ['storage.local.upload'];

    $open = collect(Router::getRoutes()->getRoutes())
        ->reject(fn (Route $route) => $route->methods() === ['GET', 'HEAD'])
        ->reject(fn (Route $route) => hasMiddleware($route, 'Authenticate', 'auth'))
        ->reject(fn (Route $route) => hasMiddleware($route, 'ThrottleRequests', 'throttle', 'ValidateSignature', 'signed'))
        ->reject(fn (Route $route) => in_array($route->getName(), $reviewed, true))
        ->map(fn (Route $route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($open)->toBe([]);
});

it('authorizes every admin route', function () {
    // Pages every staff member has (their own profile and exports, the dashboard whose widgets check permissions).
    $ownPages = ['admin.dashboard', 'admin.profile', 'admin.profile.recovery-codes', 'admin.exports.index', 'admin.exports.download'];

    $unchecked = collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_starts_with((string) $route->getName(), 'admin.'))
        ->each(fn (Route $route) => expect(hasMiddleware($route, 'EnsureAdminArea'))->toBeTrue("{$route->getName()} is outside the admin area middleware"))
        ->reject(fn (Route $route) => hasMiddleware($route, 'Authorize', 'can:'))
        ->map(fn (Route $route) => $route->getName())
        ->diff($ownPages)
        ->values()
        ->all();

    expect($unchecked)->toBe([]);
});

it('keeps judge and sponsor areas behind their own middleware', function () {
    collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_starts_with((string) $route->getName(), 'judge.'))
        ->each(fn (Route $route) => expect(hasMiddleware($route, 'EnsureJudgeArea') && hasMiddleware($route, 'RequireTwoFactor'))->toBeTrue($route->getName()));

    collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_starts_with((string) $route->getName(), 'sponsor.'))
        ->each(fn (Route $route) => expect(hasMiddleware($route, 'EnsureSponsorArea'))->toBeTrue($route->getName()));
});

it('requires a login for the account area and the upload API', function () {
    collect(Router::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => str_starts_with((string) $route->getName(), 'account.') || str_starts_with((string) $route->getName(), 'uploads.'))
        ->each(fn (Route $route) => expect(hasMiddleware($route, 'Authenticate'))->toBeTrue($route->getName()));
});
