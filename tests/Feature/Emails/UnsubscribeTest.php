<?php

use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use App\Mail\TemplateMail;
use App\Models\EmailLog;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\User;
use App\Services\Mail\Unsubscribe;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/EmailTestSupport.php';

function unsubscribeUrl(string $email, EmailCategory $category): string
{
    return app(Unsubscribe::class)->url($email, $category);
}

it('puts a signed unsubscribe link and List-Unsubscribe headers on optional mail only', function () {
    User::factory()->create(['email' => 'user@example.com']);

    Mail::to('user@example.com')->send(new TemplateMail('reminder.deadline', ['name' => 'U']));
    Mail::to('user@example.com')->send(new TemplateMail('payment.failed', ['name' => 'U']));

    [$reminder, $receipt] = sentEmails()->all();

    $header = $reminder->getHeaders()->get('List-Unsubscribe')?->getBodyAsString();
    expect($header)->toStartWith('<'.url('email/unsubscribe/reminders'))->toContain('signature=')
        ->and($reminder->getHeaders()->get('List-Unsubscribe-Post')?->getBodyAsString())->toBe('List-Unsubscribe=One-Click')
        ->and($reminder->getHtmlBody())->toContain('email/unsubscribe/reminders')
        ->and($receipt->getHeaders()->has('List-Unsubscribe'))->toBeFalse()
        ->and($receipt->getHtmlBody())->not->toContain('unsubscribe');
});

it('shows a confirmation page and unsubscribes on POST', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $url = unsubscribeUrl('user@example.com', EmailCategory::Reminders);

    // GET never changes anything (mail scanners follow links).
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Unsubscribe')
        ->where('email', 'user@example.com')
        ->where('unsubscribed', false));
    expect($user->fresh()->wantsNotification('reminders'))->toBeTrue();

    $this->post($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Message'));

    expect($user->fresh()->wantsNotification('reminders'))->toBeFalse()
        ->and($user->fresh()->wantsNotification('results'))->toBeTrue();

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('unsubscribed', true));
});

it('supports RFC 8058 one-click POSTs without a CSRF token', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);

    $this->post(unsubscribeUrl('user@example.com', EmailCategory::Results), ['List-Unsubscribe' => 'One-Click'])->assertNoContent();

    expect($user->fresh()->wantsNotification('results'))->toBeFalse();
});

it('rejects tampered or unsigned links and transactional categories', function () {
    $user = User::factory()->create(['email' => 'user@example.com']);
    $url = unsubscribeUrl('user@example.com', EmailCategory::Reminders);

    $this->post(str_replace('user%40example.com', 'other%40example.com', $url))->assertForbidden();
    $this->post('/email/unsubscribe/reminders?email=user@example.com')->assertForbidden();
    $this->get(URL::signedRoute('email.unsubscribe', ['category' => 'transactional', 'email' => 'user@example.com']))->assertNotFound();

    expect($user->fresh()->wantsNotification('reminders'))->toBeTrue();
});

it('takes marketing unsubscribes off the newsletter and notify-me lists', function () {
    confirmedSubscription(NewsletterSubscriber::class, 'fan@example.com');
    confirmedSubscription(NotifyRequest::class, 'fan@example.com');

    $this->post(unsubscribeUrl('fan@example.com', EmailCategory::Marketing))->assertOk();

    expect(NewsletterSubscriber::query()->where('email', 'fan@example.com')->value('unsubscribed_at'))->not->toBeNull()
        ->and(NotifyRequest::query()->where('email', 'fan@example.com')->exists())->toBeFalse();
});

it('stops optional mail to opted-out users but still sends transactional mail', function () {
    User::factory()->create(['email' => 'quiet@example.com', 'notification_preferences' => ['reminders' => false]]);

    Mail::to('quiet@example.com')->send(new TemplateMail('reminder.cart_abandoned', ['name' => 'Q']));
    Mail::to('quiet@example.com')->send(new TemplateMail('payment.received', ['name' => 'Q']));

    expect(sentEmails()->map(fn ($email) => $email->getSubject())->all())->toHaveCount(1)
        ->and(EmailLog::query()->orderBy('id')->pluck('status')->all())->toBe([EmailStatus::OptedOut, EmailStatus::Sent]);
});

it('treats a newsletter sign-up as consent for announcements despite the account default', function () {
    // Marketing is off by default for accounts…
    User::factory()->create(['email' => 'member@example.com']);
    Mail::to('member@example.com')->send(new TemplateMail('edition.announced', []));
    expect(sentTo())->toBe([]);

    // …but an explicit, confirmed newsletter subscription counts.
    confirmedSubscription(NewsletterSubscriber::class, 'member@example.com');
    Mail::to('member@example.com')->send(new TemplateMail('edition.announced', []));
    expect(sentTo())->toBe(['member@example.com']);
});
