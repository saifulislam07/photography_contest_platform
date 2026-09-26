<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Services\PublicSite;
use App\Settings\GeneralSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function show(PublicSite $site): Response
    {
        seo()->title(__('Contact'))->description(__('Questions about the contest? Contact us.'));

        return Inertia::render('Public/Contact', [
            'intro' => $site->pageIntro('contact'),
            'supportEmail' => app(GeneralSettings::class)->support_email,
        ]);
    }

    /**
     * Throttled (`throttle:contact`) and protected by Turnstile (`turnstile`) in routes/web.php.
     */
    public function store(Request $request, GeneralSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        $message = ContactMessage::create([
            ...$data,
            'user_id' => $request->user()?->id,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        Mail::to($settings->support_email)->queue(new ContactMessageReceived($message));

        return back()->with('status', __('Thank you — your message has been sent. We usually reply within two working days.'));
    }
}
