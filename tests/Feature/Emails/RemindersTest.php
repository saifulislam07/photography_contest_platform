<?php

use App\Enums\CartStatus;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\PricingModel;
use App\Mail\TemplateMail;
use App\Models\Cart;
use App\Models\Edition;
use App\Models\FeeTier;
use App\Models\ReminderSend;
use App\Models\User;
use App\Services\Entries\CartService;
use App\Services\Notifications\ReminderSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/EmailTestSupport.php';

beforeEach(fn () => Mail::fake());

/**
 * @return list<string>
 */
function remindedEmails(string $key): array
{
    return Mail::queued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === $key)
        ->map(fn (TemplateMail $mail) => $mail->to[0]['address'])
        ->sort()->values()->all();
}

it('picks only the smallest due offset', function () {
    $schedule = new ReminderSchedule;
    $deadline = Carbon::parse('2027-03-31 18:00');

    expect($schedule->dueOffset($deadline, [168, 48, 24], Carbon::parse('2027-03-20 12:00')))->toBeNull()
        ->and($schedule->dueOffset($deadline, [168, 48, 24], Carbon::parse('2027-03-25 12:00')))->toBe(168)
        ->and($schedule->dueOffset($deadline, [168, 48, 24], Carbon::parse('2027-03-30 12:00')))->toBe(48)
        ->and($schedule->dueOffset($deadline, [168, 48, 24], Carbon::parse('2027-03-31 10:00')))->toBe(24)
        ->and($schedule->dueOffset($deadline, [168, 48, 24], Carbon::parse('2027-03-31 18:00')))->toBeNull();
});

it('reminds opted-in users with unfinished entries or a past entry, and nobody else', function () {
    $edition = emailEdition(now()->addHours(30)->toDateTimeString());
    $past = Edition::factory()->create(['year' => 2026]);

    $draft = User::factory()->create(['email' => 'draft@example.com']);
    entryFor($draft, $edition, EntryStatus::Draft);

    $inCart = User::factory()->create(['email' => 'cart@example.com']);
    entryFor($inCart, $edition, EntryStatus::InCart);

    $returning = User::factory()->create(['email' => 'returning@example.com']);
    entryFor($returning, $past, EntryStatus::Submitted);

    $alreadyIn = User::factory()->create(['email' => 'already-in@example.com']);
    entryFor($alreadyIn, $past, EntryStatus::Submitted);
    entryFor($alreadyIn, $edition, EntryStatus::Submitted);

    $optedOut = User::factory()->create(['email' => 'opted-out@example.com', 'notification_preferences' => ['reminders' => false]]);
    entryFor($optedOut, $edition, EntryStatus::Draft);

    $unverified = User::factory()->unverified()->create(['email' => 'unverified@example.com']);
    entryFor($unverified, $edition, EntryStatus::Draft);

    User::factory()->create(['email' => 'stranger@example.com']);

    $this->artisan('reminders:send')->assertSuccessful();

    expect(remindedEmails('reminder.deadline'))->toBe(['cart@example.com', 'draft@example.com', 'returning@example.com']);

    $mail = Mail::queued(TemplateMail::class)->first(fn (TemplateMail $m) => $m->to[0]['address'] === 'draft@example.com');
    expect($mail->data)->toMatchArray(['time_left' => '48 hours', 'draft_count' => 1, 'edition_name' => 'Photo Contest 2027'])
        ->and($mail->data['deadline'])->toContain('('.$edition->timezone.')');
});

it('never sends the same reminder twice, but sends the next offset later', function () {
    $edition = emailEdition(now()->addHours(30)->toDateTimeString());
    $user = User::factory()->create();
    entryFor($user, $edition, EntryStatus::Draft);

    $this->artisan('reminders:send');
    $this->artisan('reminders:send');

    expect(remindedEmails('reminder.deadline'))->toHaveCount(1)
        ->and(ReminderSend::query()->pluck('key')->all())->toBe(["deadline:{$edition->id}:48h"]);

    // 10 hours later the 24-hour reminder is due.
    $this->travel(10)->hours();
    $this->artisan('reminders:send');
    $this->artisan('reminders:send');

    expect(remindedEmails('reminder.deadline'))->toHaveCount(2)
        ->and(ReminderSend::query()->where('email', $user->email)->count())->toBe(2);
});

it('sends nothing once entries are closed or outside the offsets', function () {
    $edition = emailEdition(now()->addDays(20)->toDateTimeString());
    entryFor(User::factory()->create(), $edition, EntryStatus::Draft);

    $this->artisan('reminders:send');
    expect(Mail::queued(TemplateMail::class))->toBeEmpty();

    $this->travel(21)->days();
    $edition->forceFill(['current_phase' => EditionPhase::Closed])->save();
    $this->artisan('reminders:send');
    expect(Mail::queued(TemplateMail::class))->toBeEmpty();
});

it('warns before a price increase when the next period has fees', function () {
    $edition = emailEdition(now()->addDays(40)->toDateTimeString(), ['regular' => now()->addHours(20)->toDateTimeString()]);
    FeeTier::factory()->for($edition)->phase(EditionPhase::Regular)
        ->model(PricingModel::PerEntry, ['USD' => ['first_entry' => 2500]])->create();

    $user = User::factory()->create(['email' => 'price@example.com']);
    entryFor($user, $edition, EntryStatus::InCart);

    $this->artisan('reminders:send');
    $this->artisan('reminders:send');

    expect(remindedEmails('reminder.price_increase'))->toBe(['price@example.com']);

    $mail = Mail::queued(TemplateMail::class)->first(fn (TemplateMail $m) => $m->key === 'reminder.price_increase');
    expect($mail->data)->toMatchArray(['time_left' => '24 hours', 'next_period' => 'Regular']);
});

it('skips price reminders when the period has no fees', function () {
    $edition = emailEdition(now()->addDays(40)->toDateTimeString(), ['regular' => now()->addHours(20)->toDateTimeString()]);
    entryFor(User::factory()->create(), $edition, EntryStatus::InCart);

    $this->artisan('reminders:send');

    expect(remindedEmails('reminder.price_increase'))->toBe([]);
});

it('emails an abandoned cart once after 24 hours', function () {
    $edition = emailEdition(now()->addDays(40)->toDateTimeString());

    $user = User::factory()->create(['email' => 'abandoned@example.com']);
    $cart = app(CartService::class)->openOrCreate($user, $edition->id);
    $cart->items()->create(['entry_id' => entryFor($user, $edition, EntryStatus::InCart)->id]);

    $fresh = User::factory()->create(['email' => 'fresh@example.com']);
    app(CartService::class)->openOrCreate($fresh, $edition->id);

    $this->artisan('reminders:send');
    expect(remindedEmails('reminder.cart_abandoned'))->toBe([]);

    $this->travel(25)->hours();
    $fresh->carts()->first()?->items()->create(['entry_id' => entryFor($fresh, $edition, EntryStatus::InCart)->id]);

    $this->artisan('reminders:send');
    $this->artisan('reminders:send');

    expect(remindedEmails('reminder.cart_abandoned'))->toBe(['abandoned@example.com']);

    $mail = Mail::queued(TemplateMail::class)->first(fn (TemplateMail $m) => $m->key === 'reminder.cart_abandoned');
    expect($mail->data['item_count'])->toBe(1);

    // A paid (closed) cart is never reminded.
    $cart->close(CartStatus::CheckedOut);
    ReminderSend::query()->delete();
    $this->artisan('reminders:send');
    expect(remindedEmails('reminder.cart_abandoned'))->toBe(['abandoned@example.com']);
});
