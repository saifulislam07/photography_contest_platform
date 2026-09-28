<?php

use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use App\Mail\SubscriptionConfirmation;
use App\Mail\TemplateMail;
use App\Mail\TemplateMailable;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Services\Mail\TemplateCatalog;
use App\Services\Mail\TemplateRenderer;
use App\Settings\GeneralSettings;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/EmailTestSupport.php';

function renderer(): TemplateRenderer
{
    return new TemplateRenderer;
}

it('fills variables in subject and body', function () {
    $rendered = renderer()->render('Hello {{ name }}', 'Order {{order_number}} for {{name}}.', ['name' => 'Ayesha', 'order_number' => 'PC27-000001']);

    expect($rendered->subject)->toBe('Hello Ayesha')
        ->and($rendered->blocks)->toBe([['type' => 'markdown', 'text' => 'Order PC27-000001 for Ayesha.']]);
});

it('escapes HTML and Markdown in values so they stay literal text', function () {
    $body = renderer()->body('Hi {{name}}', ['name' => '<script>alert(1)</script> **bold** [x](https://evil.test) # h']);

    expect($body)->not->toContain('<script>')
        ->toContain('&lt;script&gt;')
        ->toContain('\*\*bold\*\*')
        ->toContain('\[x\](https://evil.test)')
        ->toContain('\# h');

    $html = (string) (new TemplateMail('payment.failed', ['name' => '<img src=x onerror=alert(1)> *hi*']))->render();

    expect($html)->not->toContain('<img src=x')
        ->not->toContain('<em>hi</em>')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

it('never executes code or re-expands placeholders inside values', function () {
    $body = renderer()->body('{{a}} {{b}}', ['a' => '{{b}} @php echo 1; @endphp {{ phpinfo() }}', 'b' => 'B']);

    expect($body)->toContain('\{\{b\}\}')
        ->toContain('@php echo 1; @endphp')
        ->not->toContain('B B');

    // Blade in a stored template is just text.
    EmailTemplate::query()->create([
        'key' => 'payment.failed', 'category' => EmailCategory::Transactional, 'is_active' => true,
        'subject' => ['en' => 'x'], 'body' => ['en' => "{{ name }} @php(system('whoami')) {!! 'raw' !!}"],
    ]);

    $html = (string) (new TemplateMail('payment.failed', ['name' => 'Ayesha']))->render();

    expect($html)->toContain('@php(system(')->toContain('{!! ')->toContain('Ayesha');
});

it('only accepts http(s) URLs in *_url variables', function () {
    $blocks = renderer()->render('s', '[button url="{{order_url}}"]Open[/button] [link]({{other_url}})', [
        'order_url' => 'javascript:alert(1)',
        'other_url' => 'https://example.com/a(b)',
    ])->blocks;

    // No button without a safe URL; the label stays as text.
    expect(collect($blocks)->where('type', 'button'))->toBeEmpty()
        ->and(collect($blocks)->pluck('text')->implode(' '))->toContain('Open')
        ->toContain('https://example.com/a%28b%29')
        ->not->toContain('javascript');
});

it('renders buttons, panels, lists and unknown variables', function () {
    $rendered = renderer()->render('{{missing}}Subject', "Intro\n\n[panel]{{message}}[/panel]\n\n{{entries}}\n\n[button url=\"{{order_url}}\"]View {{number}}[/button]", [
        'message' => "Line 1\nLine 2",
        'entries' => ['E27-AAA — One', 'E27-BBB — Two'],
        'order_url' => 'https://example.com/orders/1',
        'number' => 'PC27_1',
    ]);

    expect($rendered->subject)->toBe('Subject')
        ->and($rendered->blocks[1])->toBe(['type' => 'panel', 'text' => "Line 1<br>\nLine 2"])
        ->and($rendered->blocks[2]['text'])->toContain("- E27-AAA — One\n- E27-BBB — Two")
        ->and($rendered->blocks[3])->toBe(['type' => 'button', 'url' => 'https://example.com/orders/1', 'label' => 'View PC27_1']);

    expect(renderer()->unknownVariables('{{name}} {{nope}} {{ also_nope }}', ['name']))->toBe(['nope', 'also_nope']);
});

it('uses the edited template, falling back to the built-in text per locale', function () {
    Artisan::call('emails:sync-templates');

    $template = EmailTemplate::query()->where('key', 'subscription.notify_confirm')->firstOrFail();
    $template->setTranslation('subject', 'en', 'Please confirm, friend')->save();

    $mail = new SubscriptionConfirmation('notify', 'https://example.com/confirm');

    expect($mail->rendered()->subject)->toBe('Please confirm, friend')
        ->and((string) $mail->render())->toContain('https://example.com/confirm');

    // A locale without a translation falls back (app fallback, then the catalog).
    app()->setLocale('bn');
    expect($mail->rendered()->subject)->toBe('Please confirm, friend');

    $template->delete();
    expect($mail->rendered()->subject)->toBe('Confirm your '.app(GeneralSettings::class)->site_name.' notification');
})->after(fn () => app()->setLocale('en'));

it('seeds a template for every email and keeps admin edits on re-sync', function () {
    Artisan::call('emails:sync-templates');

    expect(EmailTemplate::query()->count())->toBe(count(app(TemplateCatalog::class)->all()))
        ->and(EmailTemplate::query()->pluck('key')->all())->toContain(
            'reminder.deadline', 'reminder.cart_abandoned', 'entry.submitted', 'edition.announced', 'results.published', 'verification.requested',
        );

    EmailTemplate::query()->where('key', 'payment.failed')->firstOrFail()->setTranslation('body', 'en', 'Custom')->save();
    Artisan::call('emails:sync-templates');

    expect(EmailTemplate::query()->where('key', 'payment.failed')->firstOrFail()->getTranslation('body', 'en'))->toBe('Custom');
});

it('queues every email on the mail queue behind the rate limiter', function () {
    $mail = new TemplateMail('reminder.deadline', []);

    expect($mail)->toBeInstanceOf(TemplateMailable::class)
        ->and($mail->queue)->toBe('mail')
        ->and($mail->middleware()[0])->toBeInstanceOf(RateLimited::class);

    Mail::fake();
    Mail::to('someone@example.com')->queue($mail);
    Mail::assertQueued(TemplateMail::class, fn (TemplateMail $queued) => $queued->queue === 'mail');
});

it('does not send a template an admin switched off, but always sends transactional ones', function () {
    Artisan::call('emails:sync-templates');
    EmailTemplate::query()->whereIn('key', ['reminder.deadline', 'payment.failed'])->update(['is_active' => false]);

    Mail::to('a@example.com')->send(new TemplateMail('reminder.deadline', ['name' => 'A']));
    Mail::to('b@example.com')->send(new TemplateMail('payment.failed', ['name' => 'B']));

    expect(sentTo())->toBe(['b@example.com'])
        ->and(EmailLog::query()->where('email', 'a@example.com')->value('status'))->toBe(EmailStatus::Disabled)
        ->and(EmailLog::query()->where('email', 'b@example.com')->value('status'))->toBe(EmailStatus::Sent);
});

it('logs sent mail with template, category and subject', function () {
    Mail::to('c@example.com')->send(new TemplateMail('edition.announced', ['edition_name' => 'Photo Contest 2027']));

    $log = EmailLog::query()->sole();

    expect($log->template_key)->toBe('edition.announced')
        ->and($log->category)->toBe(EmailCategory::Marketing)
        ->and($log->subject)->toBe('Photo Contest 2027 is announced')
        ->and($log->status)->toBe(EmailStatus::Sent)
        ->and($log->sent_at)->not->toBeNull();
});
