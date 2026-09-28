<?php

namespace App\Actions\Notifications;

use App\Enums\CartStatus;
use App\Enums\EntryStatus;
use App\Mail\TemplateMail;
use App\Models\Cart;
use App\Models\ReminderSend;
use App\Services\Notifications\EditionMoments;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

/**
 * One email per cart that has held unpaid entries for
 * config('notifications.reminders.abandoned_cart_after_hours') hours while the
 * edition still accepts entries.
 */
class SendAbandonedCartReminders
{
    public function __construct(private readonly EditionMoments $moments)
    {
        //
    }

    /**
     * @return int emails queued
     */
    public function handle(CarbonInterface $now): int
    {
        $cutoff = $now->copy()->subHours((int) config('notifications.reminders.abandoned_cart_after_hours', 24));
        $sent = 0;

        Cart::query()
            ->where('status', CartStatus::Open)
            ->whereHas('items', fn (Builder $items) => $items->where('created_at', '<=', $cutoff))
            ->whereHas('items.entry', fn (Builder $entries) => $entries->where('status', EntryStatus::InCart))
            ->whereHas('user', fn (Builder $users) => $users->whereNotNull('email_verified_at'))
            ->with(['user', 'edition.phaseWindows'])
            ->withCount('items')
            ->lazyById(200)
            ->each(function (Cart $cart) use ($now, &$sent) {
                $user = $cart->user;
                $edition = $cart->edition;

                if (! $user->wantsNotification('reminders') || ! $edition->acceptsSubmissionsAt($now)) {
                    return;
                }

                if (! ReminderSend::claim($user->email, "cart:{$cart->id}", $user->id)) {
                    return;
                }

                Mail::to($user)->queue(new TemplateMail('reminder.cart_abandoned', [
                    'name' => $user->name,
                    'edition_name' => $edition->name,
                    'item_count' => (int) $cart->getAttribute('items_count'),
                    'cart_url' => route('account.cart'),
                    'deadline' => $this->moments->format($edition, $this->moments->deadline($edition)),
                ]));
                $sent++;
            });

        return $sent;
    }
}
