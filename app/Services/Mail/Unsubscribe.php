<?php

namespace App\Services\Mail;

use App\Enums\EmailCategory;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One-click unsubscribe per category. The link is signed and never expires, so
 * it works from any old email; it names the address, which only its owner sees.
 */
class Unsubscribe
{
    /**
     * @param  int|null  $campaignId  a newsletter campaign (Phase 24), so its unsubscribes are counted
     */
    public function url(string $email, EmailCategory $category, ?int $campaignId = null): string
    {
        if ($category->isTransactional()) {
            throw new InvalidArgumentException('Transactional email has no unsubscribe link.');
        }

        return URL::signedRoute('email.unsubscribe', array_filter([
            'category' => $category->value,
            'email' => Str::lower(trim($email)),
            'campaign' => $campaignId,
        ]));
    }

    /**
     * Whether the address turned the category off. A registered user's preference
     * counts, except that an explicit newsletter or notify-me sign-up is consent
     * for announcements even while the account's marketing switch is off.
     */
    public function isOptedOut(string $email, EmailCategory $category): bool
    {
        $key = $category->preferenceKey();

        if ($key === null) {
            return false;
        }

        $email = Str::lower(trim($email));
        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->wantsNotification($key)) {
            return false;
        }

        return ! ($category === EmailCategory::Marketing && $this->onMarketingList($email));
    }

    /**
     * Nothing of this category would reach the address any more (for the
     * unsubscribe page).
     */
    public function isUnsubscribed(string $email, EmailCategory $category): bool
    {
        $email = Str::lower(trim($email));

        if ($category === EmailCategory::Marketing && $this->onMarketingList($email)) {
            return false;
        }

        $user = User::query()->where('email', $email)->first();

        return $user === null || ! $user->wantsNotification((string) $category->preferenceKey());
    }

    public function onMarketingList(string $email): bool
    {
        $email = Str::lower(trim($email));

        return NewsletterSubscriber::query()->active()->where('email', $email)->exists()
            || NotifyRequest::query()->confirmed()->where('email', $email)->exists();
    }

    /**
     * Turn the category off everywhere this address is known. Idempotent.
     */
    public function apply(string $email, EmailCategory $category): void
    {
        $email = Str::lower(trim($email));
        $key = $category->preferenceKey();

        if ($key === null) {
            return;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->wantsNotification($key)) {
            $user->forceFill(['notification_preferences' => [$key => false] + $user->notificationPreferences()])->save();

            activity('account')->causedBy($user)->performedOn($user)
                ->withProperties(['category' => $key, 'via' => 'email link'])
                ->log('Unsubscribed from '.$category->label());
        }

        if ($category === EmailCategory::Marketing) {
            NewsletterSubscriber::query()->where('email', $email)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);
            NotifyRequest::query()->where('email', $email)->delete();
        }
    }
}
