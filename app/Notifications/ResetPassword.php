<?php

namespace App\Notifications;

use App\Mail\TemplateMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Middleware\RateLimited;

/**
 * The password reset link (same URL as Laravel's ResetPassword), queued on
 * `mail` and rendered from the admin-editable "auth.reset_password" template.
 */
class ResetPassword extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public string $token)
    {
        $this->onQueue('mail');
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): TemplateMail
    {
        $email = $notifiable->getEmailForPasswordReset();

        return (new TemplateMail('auth.reset_password', [
            'name' => $notifiable->name,
            'reset_url' => url(route('password.reset', ['token' => $this->token, 'email' => $email], false)),
            'expires_minutes' => (string) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
        ]))->to($email);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('mail')];
    }
}
