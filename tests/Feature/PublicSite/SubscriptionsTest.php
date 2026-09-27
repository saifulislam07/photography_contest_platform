<?php

use App\Mail\SubscriptionConfirmation;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Mail::fake());

/** Pull the confirmation link out of the queued mailable. */
function confirmUrlFromMail(): string
{
    $url = null;
    Mail::assertQueued(SubscriptionConfirmation::class, function (SubscriptionConfirmation $mail) use (&$url) {
        $url = $mail->confirmUrl;

        return true;
    });

    return $url;
}

describe('notify me', function () {
    it('stores an unconfirmed request and emails a confirmation link', function () {
        $this->post(route('notify.store'), ['email' => 'Photo@Example.com', 'source' => 'home'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $request = NotifyRequest::sole();

        expect($request->email)->toBe('photo@example.com')
            ->and($request->source)->toBe('home')
            ->and($request->locale)->toBe('en')
            ->and($request->isConfirmed())->toBeFalse();

        Mail::assertQueued(SubscriptionConfirmation::class, fn ($mail) => $mail->hasTo('photo@example.com') && $mail->kind === 'notify');
    });

    it('confirms through the emailed link (double opt-in)', function () {
        $this->post(route('notify.store'), ['email' => 'photo@example.com']);

        $this->get(confirmUrlFromMail())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Message'));

        expect(NotifyRequest::sole()->isConfirmed())->toBeTrue();
    });

    it('stores only a hash of the token', function () {
        $this->post(route('notify.store'), ['email' => 'photo@example.com']);

        $plain = basename(confirmUrlFromMail());

        expect(NotifyRequest::sole()->token)->toBe(hash('sha256', $plain))->not->toBe($plain);
    });

    it('rejects unknown tokens', function () {
        $this->get(route('notify.confirm', 'not-a-real-token'))->assertNotFound();
    });

    it('does not duplicate or re-send for the same address', function () {
        $this->post(route('notify.store'), ['email' => 'photo@example.com']);
        $this->post(route('notify.store'), ['email' => 'PHOTO@example.com']);

        expect(NotifyRequest::count())->toBe(1);
        Mail::assertQueuedCount(1);
    });

    it('re-sends after a while if still unconfirmed', function () {
        $this->post(route('notify.store'), ['email' => 'photo@example.com']);
        $this->travel(10)->minutes();
        $this->post(route('notify.store'), ['email' => 'photo@example.com']);

        Mail::assertQueuedCount(2);
    });

    it('sends nothing to an already confirmed address but answers the same way', function () {
        (new NotifyRequest(['email' => 'photo@example.com', 'locale' => 'en']))
            ->forceFill(['token' => hash('sha256', 'x'), 'confirmed_at' => now()])->save();

        $this->post(route('notify.store'), ['email' => 'photo@example.com'])
            ->assertSessionHas('status', 'Almost done — check your inbox and click the link to confirm.');

        Mail::assertNothingQueued();
    });

    it('validates the email', function () {
        $this->post(route('notify.store'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');

        expect(NotifyRequest::count())->toBe(0);
    });

    it('requires Turnstile when enabled', function () {
        config(['services.turnstile.enabled' => true]);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $this->post(route('notify.store'), ['email' => 'photo@example.com'])->assertSessionHasErrors('cf-turnstile-response');

        expect(NotifyRequest::count())->toBe(0);
    });

    it('rate limits sign-ups', function () {
        foreach (range(1, 5) as $i) {
            $this->post(route('notify.store'), ['email' => "user{$i}@example.com"]);
        }

        $this->post(route('notify.store'), ['email' => 'user6@example.com'])->assertTooManyRequests();
    });
});

describe('newsletter', function () {
    it('subscribes with double opt-in and unsubscribes through a signed link', function () {
        $this->post(route('newsletter.store'), ['email' => 'reader@example.com', 'source' => 'footer'])->assertRedirect();

        $subscriber = NewsletterSubscriber::sole();
        expect($subscriber->isActive())->toBeFalse();

        $this->get(confirmUrlFromMail())->assertOk();
        expect($subscriber->fresh()->isActive())->toBeTrue();

        $unsubscribeUrl = $subscriber->fresh()->unsubscribeUrl();

        // GET only asks for confirmation (mail scanners follow links).
        $this->get($unsubscribeUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Unsubscribe')
            ->where('email', 'reader@example.com')
            ->where('unsubscribed', false));
        expect($subscriber->fresh()->isActive())->toBeTrue();

        $this->post($unsubscribeUrl)->assertOk();
        expect($subscriber->fresh()->isActive())->toBeFalse()
            ->and($subscriber->fresh()->unsubscribed_at)->not->toBeNull();
    });

    it('refuses unsigned or tampered unsubscribe links', function () {
        $subscriber = new NewsletterSubscriber(['email' => 'reader@example.com', 'locale' => 'en']);
        $subscriber->forceFill(['token' => hash('sha256', 'x'), 'confirmed_at' => now()])->save();

        $this->get(route('newsletter.unsubscribe', $subscriber))->assertForbidden();
        $this->post(URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $subscriber->id]).'x')->assertForbidden();
    });

    it('needs a fresh confirmation to re-subscribe after unsubscribing', function () {
        $subscriber = new NewsletterSubscriber(['email' => 'reader@example.com', 'locale' => 'en']);
        $subscriber->forceFill(['token' => hash('sha256', 'x'), 'confirmed_at' => now(), 'unsubscribed_at' => now()])->save();

        $this->post(route('newsletter.store'), ['email' => 'reader@example.com']);

        $fresh = $subscriber->fresh();
        expect($fresh->confirmed_at)->toBeNull()->and($fresh->unsubscribed_at)->toBeNull();
        Mail::assertQueued(SubscriptionConfirmation::class, fn ($mail) => $mail->kind === 'newsletter');
    });
});
