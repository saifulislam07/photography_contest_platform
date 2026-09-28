<?php

use App\Enums\EmailStatus;
use App\Mail\TemplateMail;
use App\Models\EmailLog;
use App\Models\EmailSuppression;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/EmailTestSupport.php';

beforeEach(fn () => config(['notifications.webhooks.secret' => 'hook-secret']));

it('sends nothing to a suppressed address, not even transactional mail', function () {
    EmailSuppression::suppress('Bounced@Example.com', 'bounce', 'postmark');

    Mail::to('bounced@example.com')->send(new TemplateMail('payment.failed', ['name' => 'X']));
    Mail::to('ok@example.com')->send(new TemplateMail('payment.failed', ['name' => 'Y']));

    expect(sentTo())->toBe(['ok@example.com'])
        ->and(EmailLog::query()->where('email', 'bounced@example.com')->value('status'))->toBe(EmailStatus::Suppressed);
});

it('suppresses hard bounces and complaints from Postmark', function () {
    Mail::to('gone@example.com')->send(new TemplateMail('payment.failed', ['name' => 'X']));
    $log = EmailLog::query()->sole();
    $log->update(['provider_message_id' => 'pm-123']);

    $this->withBasicAuth('postmark', 'hook-secret')
        ->postJson('/webhooks/mail/postmark', ['RecordType' => 'Bounce', 'Type' => 'HardBounce', 'Email' => 'gone@example.com', 'MessageID' => 'pm-123', 'Description' => 'Unknown user'])
        ->assertOk()->assertJson(['status' => 'suppressed']);

    $this->withBasicAuth('postmark', 'hook-secret')
        ->postJson('/webhooks/mail/postmark', ['RecordType' => 'SpamComplaint', 'Email' => 'angry@example.com'])
        ->assertOk();

    expect(EmailSuppression::query()->pluck('reason', 'email')->all())->toBe(['gone@example.com' => 'bounce', 'angry@example.com' => 'complaint'])
        ->and($log->fresh()->status)->toBe(EmailStatus::Bounced)
        ->and($log->fresh()->error)->toBe('Unknown user');
});

it('only logs soft bounces', function () {
    $this->withBasicAuth('postmark', 'hook-secret')
        ->postJson('/webhooks/mail/postmark', ['RecordType' => 'Bounce', 'Type' => 'SoftBounce', 'Email' => 'full@example.com'])
        ->assertOk()->assertJson(['status' => 'logged']);

    expect(EmailSuppression::query()->count())->toBe(0);
});

it('rejects webhooks without the secret', function () {
    $payload = ['RecordType' => 'SpamComplaint', 'Email' => 'victim@example.com'];

    $this->postJson('/webhooks/mail/postmark', $payload)->assertUnauthorized();
    $this->withBasicAuth('postmark', 'wrong')->postJson('/webhooks/mail/postmark', $payload)->assertUnauthorized();

    config(['notifications.webhooks.secret' => null]);
    $this->withBasicAuth('postmark', '')->postJson('/webhooks/mail/postmark', $payload)->assertUnauthorized();

    expect(EmailSuppression::query()->count())->toBe(0);
});

function mailgunPayload(array $eventData, ?int $timestamp = null, string $key = 'hook-secret'): array
{
    $timestamp ??= time();
    $token = bin2hex(random_bytes(16));

    return [
        'signature' => ['timestamp' => (string) $timestamp, 'token' => $token, 'signature' => hash_hmac('sha256', $timestamp.$token, $key)],
        'event-data' => $eventData,
    ];
}

it('verifies Mailgun signatures and suppresses permanent failures', function () {
    $this->postJson('/webhooks/mail/mailgun', mailgunPayload(['event' => 'failed', 'severity' => 'permanent', 'recipient' => 'nouser@example.com', 'reason' => 'bounce']))
        ->assertOk()->assertJson(['status' => 'suppressed']);

    $this->postJson('/webhooks/mail/mailgun', mailgunPayload(['event' => 'failed', 'severity' => 'temporary', 'recipient' => 'later@example.com']))
        ->assertOk()->assertJson(['status' => 'logged']);

    $this->postJson('/webhooks/mail/mailgun', mailgunPayload(['event' => 'complained', 'recipient' => 'spam@example.com']))
        ->assertOk();

    expect(EmailSuppression::query()->orderBy('email')->pluck('email')->all())->toBe(['nouser@example.com', 'spam@example.com']);
});

it('rejects forged or replayed Mailgun webhooks', function () {
    $this->postJson('/webhooks/mail/mailgun', mailgunPayload(['event' => 'complained', 'recipient' => 'x@example.com'], key: 'guess'))->assertUnauthorized();
    $this->postJson('/webhooks/mail/mailgun', mailgunPayload(['event' => 'complained', 'recipient' => 'x@example.com'], time() - 3600))->assertUnauthorized();

    expect(EmailSuppression::query()->count())->toBe(0);
});
