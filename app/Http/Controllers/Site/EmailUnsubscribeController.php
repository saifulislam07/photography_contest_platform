<?php

namespace App\Http\Controllers\Site;

use App\Enums\EmailCategory;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\ReminderSend;
use App\Services\Mail\Unsubscribe;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Signed unsubscribe links from reminder, results and announcement emails.
 * GET only shows a button (link scanners must not unsubscribe anyone); POST
 * unsubscribes — also used by mail clients for RFC 8058 one-click, which is why
 * the route is CSRF-exempt.
 */
class EmailUnsubscribeController extends Controller
{
    public function __construct(private readonly Unsubscribe $unsubscribe)
    {
        //
    }

    public function show(Request $request, string $category): Response
    {
        $category = $this->category($category);
        $email = (string) $request->query('email');

        seo()->title(__('Unsubscribe'))->noindex();

        return Inertia::render('Public/Unsubscribe', [
            'email' => $email,
            'unsubscribed' => $this->unsubscribe->isUnsubscribed($email, $category),
            'action' => $request->fullUrl(),
            'question' => __('Stop sending :category emails to :email?', ['category' => mb_strtolower(__($category->label())), 'email' => $email]),
        ]);
    }

    public function store(Request $request, string $category): Response|HttpResponse
    {
        $category = $this->category($category);
        $email = (string) $request->query('email');

        $wasSubscribed = ! $this->unsubscribe->isUnsubscribed($email, $category);
        $this->unsubscribe->apply($email, $category);

        // Counted once per address for the campaign whose link was used (Phase 24).
        if ($wasSubscribed && ($campaignId = (int) $request->query('campaign')) > 0 && ReminderSend::claim($email, "campaign-unsubscribe:{$campaignId}")) {
            Campaign::query()->whereKey($campaignId)->increment('unsubscribes');
        }

        // One-click requests come from the mail client, not a browser.
        if ($request->input('List-Unsubscribe') === 'One-Click') {
            return response()->noContent();
        }

        $title = __('You are unsubscribed');
        seo()->title($title)->noindex();

        return Inertia::render('Public/Message', [
            'title' => $title,
            'body' => __('You will not receive :category emails any more. You can change this in your account settings.', ['category' => mb_strtolower(__($category->label()))]),
        ]);
    }

    private function category(string $value): EmailCategory
    {
        $category = EmailCategory::tryFrom($value);

        abort_if($category === null || $category->isTransactional(), 404);

        return $category;
    }
}
