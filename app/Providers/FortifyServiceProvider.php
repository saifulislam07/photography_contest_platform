<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordConfirmedResponse;
use App\Models\User;
use App\Services\Auth\LoginFailureTracker;
use App\Support\LoadTestTraffic;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse as PasswordConfirmedResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Staff land in the admin, judges in judging, photographers in their account.
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(PasswordConfirmedResponseContract::class, PasswordConfirmedResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        // Standard credential check, plus: blocked accounts cannot log in.
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', Str::lower((string) $request->input(Fortify::username())))->first();

            if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->blocked_at !== null) {
                throw ValidationException::withMessages([
                    Fortify::username() => __('This account is blocked. Contact support if you think this is a mistake.'),
                ]);
            }

            return $user;
        });

        $this->configureViews();
        $this->configureRateLimiting();
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => $this->render('Log in', 'Auth/Login', [
            'status' => $request->session()->get('status'),
            'canResetPassword' => true,
            'turnstileRequired' => app(LoginFailureTracker::class)->requiresChallenge($request->ip()),
        ]));

        Fortify::registerView(fn () => $this->render('Create your account', 'Auth/Register', [
            'countries' => config('countries'),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => $this->render('Forgot your password?', 'Auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => $this->render('Choose a new password', 'Auth/ResetPassword', [
            'email' => $request->input('email'),
            'token' => $request->route('token'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => $this->render('Verify your email', 'Auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => $this->render('Confirm your password', 'Auth/ConfirmPassword'));

        Fortify::twoFactorChallengeView(fn () => $this->render('Two-factor authentication', 'Auth/TwoFactorChallenge'));
    }

    /**
     * Auth pages carry a title and are never indexed.
     *
     * @param  array<string, mixed>  $props
     */
    private function render(string $title, string $component, array $props = []): Response
    {
        seo()->title(__($title))->noindex();

        return Inertia::render($component, $props);
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return LoadTestTraffic::isExempt($request) ? Limit::perMinute(5)->by($throttleKey) : [
                Limit::perMinute(5)->by($throttleKey),
                Limit::perMinute(20)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->session()->get('login.id'));
        });

        RateLimiter::for('register', function (Request $request) {
            return LoadTestTraffic::isExempt($request) ? Limit::none() : [
                Limit::perMinute(3)->by('register:'.$request->ip()),
                Limit::perHour(10)->by('register-hour:'.$request->ip()),
            ];
        });

        RateLimiter::for('password-email', function (Request $request) {
            return Limit::perMinute(3)->by('password-email:'.$request->ip());
        });
    }
}
