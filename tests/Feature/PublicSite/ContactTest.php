<?php

use App\Enums\Role;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Mail::fake());

function contactPayload(array $overrides = []): array
{
    return [
        'name' => 'Rafi Ahmed',
        'email' => 'rafi@example.com',
        'subject' => 'Question about series',
        'message' => 'Can a series include one colour image?',
        ...$overrides,
    ];
}

it('shows the contact page with the support address', function () {
    $this->get(route('contact'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Contact')
        ->where('supportEmail', app(GeneralSettings::class)->support_email)
        ->where('seo.title', 'Contact — International Photography Awards'));
});

it('stores the message and emails the support address', function () {
    $this->post(route('contact.store'), contactPayload())->assertRedirect()->assertSessionHas('status');

    $message = ContactMessage::sole();

    expect($message->subject)->toBe('Question about series')
        ->and($message->ip)->toBe('127.0.0.1')
        ->and($message->handled_at)->toBeNull();

    Mail::assertQueued(ContactMessageReceived::class, fn ($mail) => $mail->hasTo(app(GeneralSettings::class)->support_email)
        && $mail->hasReplyTo('rafi@example.com')
        && $mail->queue === 'mail');
});

it('links the message to a logged-in user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('contact.store'), contactPayload());

    expect(ContactMessage::sole()->user_id)->toBe($user->id);
});

it('validates the form', function () {
    $this->post(route('contact.store'), contactPayload(['email' => 'nope', 'message' => 'short']))
        ->assertSessionHasErrors(['email', 'message']);

    expect(ContactMessage::count())->toBe(0);
    Mail::assertNothingQueued();
});

it('throttles repeated messages from the same visitor', function () {
    foreach (range(1, 3) as $i) {
        $this->post(route('contact.store'), contactPayload(['subject' => "Try {$i}"]))->assertSessionHasNoErrors();
    }

    $this->post(route('contact.store'), contactPayload(['subject' => 'Try 4']))->assertTooManyRequests();

    expect(ContactMessage::count())->toBe(3);

    // The window reopens after ten minutes.
    $this->travel(11)->minutes();
    $this->post(route('contact.store'), contactPayload(['subject' => 'Try 5']))->assertSessionHasNoErrors();
});

it('is protected by Turnstile when enabled', function () {
    config(['services.turnstile.enabled' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->post(route('contact.store'), contactPayload())->assertSessionHasErrors('cf-turnstile-response');

    expect(ContactMessage::count())->toBe(0);
});

describe('admin inbox', function () {
    it('lets support read messages and mark them handled', function () {
        $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();
        $message = ContactMessage::create(contactPayload());

        $this->actingAs($support)->get(route('admin.contact-messages.index'))->assertOk()->assertSee('Question about series');
        $this->actingAs($support)->get(route('admin.contact-messages.show', $message))->assertOk()->assertSee('Can a series include one colour image?');

        // Support has cms.view but not cms.update.
        $this->actingAs($support)->post(route('admin.contact-messages.handled', $message))->assertForbidden();

        $manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
        $this->actingAs($manager)->post(route('admin.contact-messages.handled', $message))->assertRedirect();

        expect($message->fresh()->handled_at)->not->toBeNull()
            ->and($message->fresh()->handled_by)->toBe($manager->id);
    });

    it('escapes message content in the admin', function () {
        $admin = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();
        $message = ContactMessage::create(contactPayload(['message' => '<script>alert("x")</script> please help']));

        $this->actingAs($admin)->get(route('admin.contact-messages.show', $message))
            ->assertDontSee('<script>alert("x")</script>', false)
            ->assertSee('&lt;script&gt;', false);
    });

    it('hides the inbox from finance', function () {
        $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();

        $this->actingAs($finance)->get(route('admin.contact-messages.index'))->assertForbidden();
    });
});
