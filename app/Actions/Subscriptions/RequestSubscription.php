<?php

namespace App\Actions\Subscriptions;

use App\Mail\SubscriptionConfirmation;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Starts a double opt-in for the notify-me list or the newsletter.
 *
 * The caller always shows the same message whatever happens here, so the form
 * never reveals whether an address is already on a list.
 */
class RequestSubscription
{
    /** Minimum minutes between confirmation emails to the same address. */
    private const RESEND_AFTER_MINUTES = 5;

    /**
     * @param  class-string<NotifyRequest|NewsletterSubscriber>  $model
     */
    public function handle(string $model, string $email, string $locale, ?string $source = null): void
    {
        $email = Str::lower(trim($email));

        /** @var NotifyRequest|NewsletterSubscriber $subscription */
        $subscription = $model::query()->firstOrNew(['email' => $email]);

        if ($subscription instanceof NewsletterSubscriber && $subscription->unsubscribed_at !== null) {
            // Re-subscribing after unsubscribing needs a fresh confirmation.
            $subscription->forceFill(['confirmed_at' => null, 'unsubscribed_at' => null]);
        }

        if ($subscription->exists && $subscription->isConfirmed()) {
            return;
        }

        if ($subscription->confirmation_sent_at?->greaterThan(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            return;
        }

        $subscription->fill(['locale' => $locale, 'source' => $subscription->source ?? $source]);
        $token = $subscription->issueToken(); // also saves

        Mail::to($email)->locale($locale)->queue(new SubscriptionConfirmation(
            kind: $subscription instanceof NotifyRequest ? 'notify' : 'newsletter',
            confirmUrl: route($subscription instanceof NotifyRequest ? 'notify.confirm' : 'newsletter.confirm', $token),
        ));
    }
}
