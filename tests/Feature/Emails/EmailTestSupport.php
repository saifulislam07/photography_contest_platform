<?php

use App\Actions\Editions\ActivateEdition;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\User;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Collection;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/*
 * Helpers shared by the email tests (loaded with require_once by each test file).
 * Tests use the real "array" mailer (not Mail::fake) where the send-time checks
 * — suppression, opt-out, logging — must run.
 */

/**
 * An active edition accepting entries, closing at $closesAt.
 *
 * @param  array<string, string>  $extraWindows  phase => start
 */
function emailEdition(string $closesAt, array $extraWindows = [], int $year = 2027): Edition
{
    $edition = Edition::factory()->withWindows([
        'early_bird' => now()->subDays(10)->toDateTimeString(),
        ...$extraWindows,
        'closed' => $closesAt,
    ])->create(['year' => $year, 'name' => "Photo Contest {$year}"]);

    app(ActivateEdition::class)->handle($edition);
    $edition->forceFill(['current_phase' => EditionPhase::EarlyBird])->save();

    return $edition->fresh(['phaseWindows']) ?? $edition;
}

function entryFor(User $user, Edition $edition, EntryStatus $status): Entry
{
    $category = Category::query()->where('edition_id', $edition->id)->first() ?? Category::factory()->for($edition)->create();

    $entry = Entry::factory()->for($user)->for($category)->status($status)->create();

    if ($status === EntryStatus::Submitted) {
        $entry->forceFill(['submitted_at' => now()->subYear()])->save();
    }

    return $entry;
}

/**
 * @param  class-string<NotifyRequest|NewsletterSubscriber>  $model
 */
function confirmedSubscription(string $model, string $email, string $locale = 'en'): NotifyRequest|NewsletterSubscriber
{
    $subscription = new $model(['email' => $email, 'locale' => $locale]);
    $subscription->issueToken();
    $subscription->forceFill(['confirmed_at' => now()])->save();

    return $subscription;
}

/**
 * Messages the array transport actually sent.
 *
 * @return Collection<int, Email>
 */
function sentEmails(): Collection
{
    /** @var ArrayTransport $transport */
    $transport = app('mail.manager')->mailer()->getSymfonyTransport();

    return $transport->messages()->map(fn (SentMessage $sent) => $sent->getOriginalMessage());
}

/**
 * @return list<string>
 */
function sentTo(): array
{
    return sentEmails()->map(fn (Email $email) => $email->getTo()[0]->getAddress())->values()->all();
}
