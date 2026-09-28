<?php

use App\Actions\Entries\EntryRules;
use App\Actions\Orders\Checkout;
use App\Data\EntryData;
use App\Enums\AiDeclaration;
use App\Enums\OrderStatus;
use App\Mail\TemplateMail;
use App\Models\Category;
use App\Models\GuardianConsent;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Payments/PaymentTestSupport.php';

function draftData(): EntryData
{
    return new EntryData('Title', null, AiDeclaration::None, false, []);
}

/**
 * @return array<string, string>
 */
function ageErrors(User $user, Category $category): array
{
    try {
        app(EntryRules::class)->handle($user, $category, draftData());
    } catch (ValidationException $e) {
        return array_map(fn (array $messages) => $messages[0], $e->errors());
    }

    return [];
}

function withBirthday(User $user, int $yearsAgo, int $extraDays = 0): User
{
    $user->profileOrCreate()->forceFill(['date_of_birth' => now()->subYears($yearsAgo)->subDays($extraDays)->toDateString()])->save();

    return $user->fresh('profile');
}

beforeEach(function () {
    Mail::fake();
    $this->edition = paymentEdition();
    $this->category = Category::factory()->for($this->edition)->create();
    $this->user = User::factory()->create(['country' => 'BD']);
});

it('needs no date of birth when the edition has no age rules', function () {
    expect(ageErrors($this->user, $this->category))->toBe([]);
});

it('requires a date of birth and enforces the minimum age', function () {
    $this->edition->forceFill(['settings' => [...$this->edition->settings->toArray(), 'minimum_age' => 16]])->save();
    $category = $this->category->fresh();

    expect(ageErrors($this->user, $category))->toHaveKey('account')
        ->and(ageErrors($this->user, $category)['account'])->toContain('date of birth');

    expect(ageErrors(withBirthday($this->user, 15, 300), $category)['account'])->toContain('at least 16');
    expect(ageErrors(withBirthday($this->user, 16), $category))->toBe([]);
});

it('limits youth categories to the configured age range', function () {
    $youth = Category::factory()->for($this->edition)->create(['is_youth' => true]);

    // A youth category makes the date of birth required everywhere in the edition.
    expect(ageErrors($this->user, $this->category))->toHaveKey('account');

    expect(ageErrors(withBirthday($this->user, 11), $youth))->toHaveKey('category')
        ->and(ageErrors(withBirthday($this->user, 12), $youth))->toBe([])
        ->and(ageErrors(withBirthday($this->user, 17, 360), $youth))->toBe([])
        ->and(ageErrors(withBirthday($this->user, 18), $youth))->toHaveKey('category')
        ->and(ageErrors(withBirthday($this->user, 18), $this->category))->toBe([]);

    $this->edition->forceFill(['settings' => [...$this->edition->settings->toArray(), 'youth_min_age' => 14, 'youth_max_age' => 19]])->save();
    expect(ageErrors(withBirthday($this->user, 18), $youth->fresh()))->toBe([]);
});

it('blocks checkout for a minor until a guardian confirms by email', function () {
    [$minor] = cartWithEntries($this->edition);
    withBirthday($minor, 16);

    expect(fn () => app(Checkout::class)->handle($minor, $this->edition))
        ->toThrow(ValidationException::class, 'parent or guardian');

    // The cart shows the consent panel.
    $this->actingAs($minor)->get(route('account.cart'))
        ->assertInertia(fn (Assert $page) => $page->where('guardian.required', true)->where('guardian.consent', null));

    $this->actingAs($minor)->post(route('account.guardian-consent'), ['guardian_name' => 'Nasrin Rahman', 'guardian_email' => 'Mother@Example.com'])
        ->assertRedirect()->assertSessionHas('status');

    $consent = GuardianConsent::query()->sole();
    expect($consent->guardian_email)->toBe('mother@example.com')->and($consent->isConfirmed())->toBeFalse();

    $url = null;
    Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail) use (&$url) {
        $url = $mail->data['confirm_url'] ?? null;

        return $mail->key === 'guardian.consent_request' && $mail->hasTo('mother@example.com');
    });

    // Still blocked while waiting.
    expect(fn () => app(Checkout::class)->handle($minor, $this->edition))->toThrow(ValidationException::class);

    // The guardian opens the link (no login) and agrees.
    auth()->logout();
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/GuardianConsent')->where('confirmed', false));
    $this->post(route('guardian-consent.confirm', basename((string) $url)), ['agree' => '0'])->assertSessionHasErrors('agree');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->post(route('guardian-consent.confirm', basename((string) $url)), ['agree' => '1'])->assertRedirect();

    $consent->refresh();
    expect($consent->confirmed_at)->not->toBeNull()->and($consent->confirmed_ip)->toBe('203.0.113.9');

    $order = app(Checkout::class)->handle($minor->fresh(), $this->edition);
    expect($order->status)->toBe(OrderStatus::Pending);
});

it('rejects the entrant\'s own address as guardian and unknown tokens', function () {
    [$minor] = cartWithEntries($this->edition);
    withBirthday($minor, 15);

    $this->actingAs($minor)->post(route('account.guardian-consent'), ['guardian_name' => 'Me', 'guardian_email' => $minor->email])
        ->assertSessionHasErrors('guardian_email');

    $this->get(route('guardian-consent.show', 'not-a-real-token'))->assertNotFound();
});

it('checks ages for categories loaded together (no lazy loading)', function () {
    Category::factory()->for($this->edition)->create(['is_youth' => true]);
    $user = User::query()->whereKey(withBirthday($this->user, 14)->id)->get()->first();

    $errors = Category::query()->where('edition_id', $this->edition->id)->get()
        ->mapWithKeys(fn (Category $category) => [$category->id => ageErrors($user, $category)]);

    expect($errors)->toHaveCount(2)->and($errors->filter()->keys()->all())->toBe([]);
});

it('lets adults check out without any consent', function () {
    [$adult] = cartWithEntries($this->edition);
    withBirthday($adult, 30);

    expect(app(Checkout::class)->handle($adult, $this->edition)->status)->toBe(OrderStatus::Pending);
});
