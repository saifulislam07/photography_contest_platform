<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Long-wait alerts (thresholds: `waits` in config/horizon.php) go to operations (Phase 20).
        if ($email = config('operations.alert_email')) {
            Horizon::routeMailNotificationsTo($email);
        }

        if ($slack = config('operations.slack_webhook_url')) {
            Horizon::routeSlackNotificationsTo($slack);
        }
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        // Only super-admins (Horizon itself always allows the local environment).
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user?->isSuperAdmin() ?? false);
    }
}
