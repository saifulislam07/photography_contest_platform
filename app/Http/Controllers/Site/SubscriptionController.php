<?php

namespace App\Http\Controllers\Site;

use App\Actions\Subscriptions\RequestSubscription;
use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notify-me list and newsletter, both double opt-in. Sign-up responses never
 * reveal whether an address was already on a list.
 */
class SubscriptionController extends Controller
{
    public function requestNotify(Request $request, RequestSubscription $subscribe): RedirectResponse
    {
        $data = $this->validateEmail($request);

        $subscribe->handle(NotifyRequest::class, $data['email'], app()->getLocale(), $data['source'] ?? null);

        return back()->with('status', __('Almost done — check your inbox and click the link to confirm.'));
    }

    public function confirmNotify(string $token): Response
    {
        $request = NotifyRequest::query()->whereToken($token)->first();

        abort_if($request === null, 404);

        if (! $request->isConfirmed()) {
            $request->forceFill(['confirmed_at' => now()])->save();
        }

        return $this->message(__('You are on the list'), __('We will email you as soon as entries open.'));
    }

    public function subscribeNewsletter(Request $request, RequestSubscription $subscribe): RedirectResponse
    {
        $data = $this->validateEmail($request);

        $subscribe->handle(NewsletterSubscriber::class, $data['email'], app()->getLocale(), $data['source'] ?? null);

        return back()->with('status', __('Almost done — check your inbox and click the link to confirm.'));
    }

    public function confirmNewsletter(string $token): Response
    {
        $subscriber = NewsletterSubscriber::query()->whereToken($token)->first();

        abort_if($subscriber === null, 404);

        if (! $subscriber->isConfirmed()) {
            $subscriber->forceFill(['confirmed_at' => now(), 'unsubscribed_at' => null])->save();
        }

        return $this->message(__('Subscription confirmed'), __('Thanks! You will receive our newsletter.'));
    }

    /**
     * Signed link from newsletter emails. GET only shows a confirmation button, so
     * mail scanners that follow links do not unsubscribe people.
     */
    public function showUnsubscribe(NewsletterSubscriber $subscriber): Response
    {
        seo()->title(__('Unsubscribe'))->noindex();

        return Inertia::render('Public/Unsubscribe', [
            'email' => $subscriber->email,
            'unsubscribed' => $subscriber->unsubscribed_at !== null,
            'action' => request()->fullUrl(),
        ]);
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): Response
    {
        if ($subscriber->unsubscribed_at === null) {
            $subscriber->forceFill(['unsubscribed_at' => now()])->save();
        }

        return $this->message(__('You are unsubscribed'), __('You will not receive the newsletter any more.'));
    }

    /**
     * @return array{email: string, source?: string|null}
     */
    private function validateEmail(Request $request): array
    {
        /** @var array{email: string, source?: string|null} */
        return $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'source' => ['nullable', 'string', 'max:50', 'alpha_dash'],
        ]);
    }

    private function message(string $title, string $body): Response
    {
        seo()->title($title)->noindex();

        return Inertia::render('Public/Message', ['title' => $title, 'body' => $body]);
    }
}
