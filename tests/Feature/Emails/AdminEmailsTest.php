<?php

use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\EmailSuppression;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

function emailStaff(Role $role): User
{
    return User::factory()->withRole($role)->withTwoFactor()->create();
}

beforeEach(fn () => Artisan::call('emails:sync-templates'));

it('lists and edits templates for contest managers', function () {
    $manager = emailStaff(Role::ContestManager);

    $this->actingAs($manager)->get(route('admin.emails.templates.index'))
        ->assertOk()->assertSee('Deadline reminder')->assertSee('Payment received');

    $this->actingAs($manager)->get(route('admin.emails.templates.edit', 'reminder.deadline'))
        ->assertOk()->assertSee('{{edition_name}}', false)->assertSee('Send test to me');

    $this->actingAs($manager)->put(route('admin.emails.templates.update', 'reminder.deadline'), [
        'subject' => ['en' => 'Last call: {{edition_name}}'],
        'body' => ['en' => 'Hi {{name}}, hurry.'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $template = EmailTemplate::query()->where('key', 'reminder.deadline')->firstOrFail();

    expect($template->getTranslation('subject', 'en'))->toBe('Last call: {{edition_name}}')
        ->and($template->is_active)->toBeFalse(); // checkbox not sent = switched off
});

it('rejects unknown variables and missing text', function () {
    $this->actingAs(emailStaff(Role::ContestManager))
        ->put(route('admin.emails.templates.update', 'payment.failed'), [
            'subject' => ['en' => 'Hi {{password}}'],
            'body' => ['en' => ''],
        ])
        ->assertSessionHasErrors(['subject.en', 'body.en']);

    expect(EmailTemplate::query()->where('key', 'payment.failed')->firstOrFail()->getTranslation('subject', 'en'))
        ->toBe('Your payment did not go through — order {{order_number}}');
});

it('lets support view but not change templates or suppressions', function () {
    $support = emailStaff(Role::Support);

    $this->actingAs($support)->get(route('admin.emails.templates.index'))->assertOk();
    $this->actingAs($support)->get(route('admin.emails.log'))->assertOk();
    $this->actingAs($support)->put(route('admin.emails.templates.update', 'payment.failed'), ['subject' => ['en' => 'x'], 'body' => ['en' => 'y']])->assertForbidden();
    $this->actingAs($support)->post(route('admin.emails.suppressions.store'), ['email' => 'x@example.com'])->assertForbidden();

    $this->actingAs(emailStaff(Role::Finance))->get(route('admin.emails.templates.index'))->assertForbidden();
});

it('previews unsaved text with sample data', function () {
    $this->actingAs(emailStaff(Role::ContestManager))
        ->postJson(route('admin.emails.templates.preview', 'payment.received'), [
            'subject' => 'Paid: {{order_number}}',
            'body' => "# Thanks {{name}}\n\n[button url=\"{{order_url}}\"]Open[/button] {{typo}}",
        ])
        ->assertOk()
        ->assertJsonPath('subject', 'Paid: PC27-000042')
        ->assertJsonPath('unknown', ['typo'])
        ->assertJson(fn ($json) => $json->where('html', fn (string $html) => str_contains($html, 'Thanks Ayesha Rahman') && str_contains($html, 'https://example.com/account/orders/42'))->etc());
});

it('sends a test of the current form to the signed-in admin', function () {
    Mail::fake();
    $admin = emailStaff(Role::SuperAdmin);

    $this->actingAs($admin)->post(route('admin.emails.templates.test', 'edition.announced'), [
        'subject' => ['en' => 'Draft {{edition_name}}'],
        'body' => ['en' => 'Draft body'],
    ])->assertSessionHas('status');

    Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => $mail->hasTo($admin->email)
        && $mail->rendered()->subject === '[Test] Draft Photo Contest 2027');

    // Nothing was saved.
    expect(EmailTemplate::query()->where('key', 'edition.announced')->firstOrFail()->getTranslation('subject', 'en'))->toBe('{{edition_name}} is announced');
});

it('resets a template to the built-in text', function () {
    $template = EmailTemplate::query()->where('key', 'payment.failed')->firstOrFail();
    $template->setTranslation('body', 'en', 'Broken')->save();

    $this->actingAs(emailStaff(Role::ContestManager))->post(route('admin.emails.templates.reset', $template))->assertRedirect();

    expect($template->fresh()->getTranslation('body', 'en'))->toContain('the payment of {{total}} was not completed');
});

it('blocks and releases addresses by hand', function () {
    $admin = emailStaff(Role::SuperAdmin);

    $this->actingAs($admin)->post(route('admin.emails.suppressions.store'), ['email' => 'Spammer@Example.com', 'details' => 'Asked us to stop'])->assertRedirect();

    $suppression = EmailSuppression::query()->sole();
    expect($suppression->email)->toBe('spammer@example.com')->and($suppression->reason)->toBe('manual');

    $this->actingAs($admin)->get(route('admin.emails.suppressions.index'))->assertOk()->assertSee('spammer@example.com');
    $this->actingAs($admin)->delete(route('admin.emails.suppressions.destroy', $suppression))->assertRedirect();

    expect(EmailSuppression::query()->count())->toBe(0);
});
