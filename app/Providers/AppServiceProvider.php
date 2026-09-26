<?php

namespace App\Providers;

use App\Listeners\AuthActivitySubscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $strict = ! $this->app->isProduction();

        Model::preventLazyLoading($strict);
        Model::preventSilentlyDiscardingAttributes($strict);
        Model::preventAccessingMissingAttributes($strict);

        // Admin panel views live in resources/views/admin and are addressed as admin::view.
        View::addNamespace('admin', resource_path('views/admin'));
        Blade::anonymousComponentPath(resource_path('views/admin/components'), 'admin');

        // Super-admins pass every gate and policy check.
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(8));

        Event::subscribe(AuthActivitySubscriber::class);
    }
}
