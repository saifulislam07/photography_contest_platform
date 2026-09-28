<?php

use App\Actions\Orders\Checkout;
use App\Actions\Orders\CompleteOrder;
use App\Enums\EditionPhase;
use App\Events\EditionPhaseChanged;
use App\Mail\EntriesSubmitted;
use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\EmailSuppression;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/EmailTestSupport.php';
require_once __DIR__.'/../Payments/PaymentTestSupport.php';

it('emails the notify-me list and newsletter subscribers once when an edition is announced', function () {
    Mail::fake();
    config(['notifications.announcement_batch_size' => 2]);

    confirmedSubscription(NotifyRequest::class, 'notify@example.com', 'bn');
    confirmedSubscription(NotifyRequest::class, 'both@example.com');
    confirmedSubscription(NewsletterSubscriber::class, 'both@example.com');
    confirmedSubscription(NewsletterSubscriber::class, 'reader@example.com');
    confirmedSubscription(NewsletterSubscriber::class, 'bounced@example.com');
    EmailSuppression::suppress('bounced@example.com', 'bounce');

    // Not confirmed / unsubscribed: never mailed.
    (new NotifyRequest(['email' => 'pending@example.com', 'locale' => 'en']))->issueToken();
    confirmedSubscription(NewsletterSubscriber::class, 'gone@example.com')->forceFill(['unsubscribed_at' => now()])->save();

    $edition = Edition::factory()->withWindows(['announced' => now()->subHour()->toDateTimeString(), 'early_bird' => now()->addWeek()->toDateTimeString()])->create(['name' => 'Photo Contest 2027']);

    EditionPhaseChanged::dispatch($edition, EditionPhase::Draft, EditionPhase::Announced, false);
    EditionPhaseChanged::dispatch($edition, EditionPhase::Draft, EditionPhase::Announced, true); // forced again later

    $queued = Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'edition.announced');

    expect($queued->map(fn (TemplateMail $mail) => $mail->to[0]['address'])->sort()->values()->all())
        ->toBe(['both@example.com', 'notify@example.com', 'reader@example.com'])
        ->and($queued->first(fn (TemplateMail $mail) => $mail->to[0]['address'] === 'notify@example.com')->locale)->toBe('en') // bn not enabled
        ->and($queued->first()->data['edition_name'])->toBe('Photo Contest 2027')
        ->and($queued->first()->data['opens_at'])->toContain('('.$edition->timezone.')');
});

it('ignores other phase changes', function () {
    Mail::fake();
    confirmedSubscription(NotifyRequest::class, 'notify@example.com');

    EditionPhaseChanged::dispatch(Edition::factory()->create(), EditionPhase::Announced, EditionPhase::EarlyBird, false);

    Mail::assertNothingQueued();
});

it('confirms submitted entries when an order is completed', function () {
    Mail::fake();
    config(['payments.gateways.fake.enabled' => true]);
    $edition = paymentEdition();
    [$user, , $entries] = cartWithEntries($edition);

    $order = app(Checkout::class)->handle($user, $edition);
    app(CompleteOrder::class)->handle($order, null);

    Mail::assertQueued(EntriesSubmitted::class, function (EntriesSubmitted $mail) use ($user, $entries) {
        $data = $mail->variables();

        return $mail->hasTo($user->email)
            && $data['entry_count'] === 2
            && str_contains(implode(' ', $data['entries']), $entries[0]->code);
    });
});
