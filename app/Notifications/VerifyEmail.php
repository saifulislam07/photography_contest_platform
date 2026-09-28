<?php

namespace App\Notifications;

use App\Mail\TemplateMail;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * The email verification link (same URL as Laravel's VerifyEmail), queued on
 * `mail` and rendered from the admin-editable "auth.verify_email" template.
 */
class VerifyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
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
        return (new TemplateMail('auth.verify_email', [
            'name' => $notifiable->name,
            'verify_url' => $this->verificationUrl($notifiable),
        ]))->to($notifiable->getEmailForVerification());
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('mail')];
    }

    private function verificationUrl(User $notifiable): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) Config::get('auth.verification.expire', 60)),
            ['id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification())],
        );
    }
}
