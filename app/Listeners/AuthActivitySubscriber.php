<?php

namespace App\Listeners;

use App\Services\Auth\LoginFailureTracker;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\Request;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes authentication and two-factor events to the `auth` activity log.
 *
 * Registered explicitly in AppServiceProvider. Methods are named on*() rather
 * than handle*() so Laravel's event discovery doesn't register them a second time.
 */
class AuthActivitySubscriber
{
    public function __construct(private readonly LoginFailureTracker $failures)
    {
        //
    }

    // The subscriber lives for the whole app lifetime, so always read the current request.
    private function request(): Request
    {
        return request();
    }

    public function onLogin(Login $event): void
    {
        $this->failures->clear($this->request()->ip());
        $this->log('login', 'Logged in', $event->user, ['remember' => $event->remember]);
    }

    public function onLogout(Logout $event): void
    {
        $this->log('logout', 'Logged out', $event->user);
    }

    public function onFailed(Failed $event): void
    {
        $this->failures->record($this->request()->ip());

        $this->log('login_failed', 'Failed login attempt', $event->user, [
            'email' => $event->credentials['email'] ?? null,
        ]);
    }

    public function onLockout(Lockout $event): void
    {
        $this->log('lockout', 'Too many login attempts', null, [
            'email' => $event->request->input('email'),
        ]);
    }

    public function onVerified(Verified $event): void
    {
        $this->log('email_verified', 'Verified email address', $event->user);
    }

    public function onPasswordReset(PasswordReset $event): void
    {
        $this->log('password_reset', 'Reset password', $event->user);
    }

    public function onTwoFactorEnabled(TwoFactorAuthenticationEnabled $event): void
    {
        $this->log('two_factor_enabled', 'Started two-factor setup', $event->user);
    }

    public function onTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->log('two_factor_confirmed', 'Confirmed two-factor authentication', $event->user);
    }

    public function onTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->log('two_factor_disabled', 'Disabled two-factor authentication', $event->user);
    }

    public function onTwoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->log('two_factor_failed', 'Failed two-factor challenge', $event->user);
    }

    public function onRecoveryCodeUsed(RecoveryCodeReplaced $event): void
    {
        $this->log('two_factor_recovery_code_used', 'Used a two-factor recovery code', $event->user);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'onLogin',
            Logout::class => 'onLogout',
            Failed::class => 'onFailed',
            Lockout::class => 'onLockout',
            Verified::class => 'onVerified',
            PasswordReset::class => 'onPasswordReset',
            TwoFactorAuthenticationEnabled::class => 'onTwoFactorEnabled',
            TwoFactorAuthenticationConfirmed::class => 'onTwoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'onTwoFactorDisabled',
            TwoFactorAuthenticationFailed::class => 'onTwoFactorFailed',
            RecoveryCodeReplaced::class => 'onRecoveryCodeUsed',
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(string $event, string $description, mixed $user, array $properties = []): void
    {
        $logger = activity('auth')
            ->event($event)
            ->withProperties([
                ...$properties,
                'ip' => $this->request()->ip(),
                'user_agent' => substr((string) $this->request()->userAgent(), 0, 255),
            ]);

        if ($user instanceof Model) {
            $logger->causedBy($user)->performedOn($user);
        }

        $logger->log($description);
    }
}
