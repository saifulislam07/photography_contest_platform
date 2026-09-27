<?php

use App\Enums\Role;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\MailConfigurator;
use App\Services\SitemapStatus;
use App\Settings\AnalyticsSettings;
use App\Settings\BrandingSettings;
use App\Settings\MailSettings;
use App\Settings\SeoSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function servicesAdmin(Role $role = Role::SuperAdmin): User
{
    return User::factory()->withRole($role)->withTwoFactor()->create();
}

// --- Mail -----------------------------------------------------------------

it('saves SMTP settings with the password encrypted at rest', function () {
    $this->actingAs(servicesAdmin())
        ->put(route('admin.settings.mail.update'), [
            'use_custom' => '1', 'host' => 'smtp.example.test', 'port' => 465, 'scheme' => 'smtps',
            'username' => 'mailer', 'password' => 's3cret-pass', 'from_address' => 'awards@example.test', 'from_name' => 'Awards',
        ])
        ->assertSessionHasNoErrors();

    $settings = app(MailSettings::class)->refresh();
    $stored = DB::table('settings')->where('group', 'mail')->where('name', 'password')->value('payload');

    expect($settings->host)->toBe('smtp.example.test')
        ->and($settings->scheme)->toBe('smtps')
        ->and($settings->password)->toBe('s3cret-pass')
        ->and($stored)->not->toContain('s3cret-pass');
});

it('keeps the saved SMTP password when the field is left blank, and can remove it', function () {
    $settings = app(MailSettings::class);
    $settings->password = 'keep-me';
    $settings->save();

    $payload = ['use_custom' => '0', 'host' => '', 'port' => 587, 'scheme' => '', 'password' => ''];

    $this->actingAs(servicesAdmin())->put(route('admin.settings.mail.update'), $payload)->assertSessionHasNoErrors();
    expect(app(MailSettings::class)->refresh()->password)->toBe('keep-me');

    $this->put(route('admin.settings.mail.update'), [...$payload, 'forget_password' => '1'])->assertSessionHasNoErrors();
    expect(app(MailSettings::class)->refresh()->password)->toBeNull();
});

it('requires a host when custom SMTP is switched on', function () {
    $this->actingAs(servicesAdmin())
        ->put(route('admin.settings.mail.update'), ['use_custom' => '1', 'host' => '', 'port' => 587])
        ->assertSessionHasErrors('host');
});

it('applies saved SMTP settings to the mail config', function () {
    $settings = app(MailSettings::class);
    $settings->use_custom = true;
    $settings->host = 'smtp.example.test';
    $settings->port = 2525;
    $settings->username = 'user';
    $settings->password = 'pass';
    $settings->from_address = 'awards@example.test';
    $settings->save();

    app(MailConfigurator::class)->apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.example.test')
        ->and(config('mail.mailers.smtp.port'))->toBe(2525)
        ->and(config('mail.mailers.smtp.password'))->toBe('pass')
        ->and(config('mail.from.address'))->toBe('awards@example.test');
});

it('leaves the .env mail config alone while custom SMTP is off', function () {
    app(MailConfigurator::class)->apply();

    expect(config('mail.default'))->toBe('array');
});

it('sends a test email right away', function () {
    $this->actingAs(servicesAdmin())
        ->post(route('admin.settings.mail.test'), ['to' => 'check@example.test'])
        ->assertSessionHas('status');

    $messages = app('mailer')->getSymfonyTransport()->messages();

    expect($messages)->toHaveCount(1)
        ->and($messages->first()->getEnvelope()->getRecipients()[0]->getAddress())->toBe('check@example.test');
});

it('lets contest managers view but not change mail settings', function () {
    $manager = servicesAdmin(Role::ContestManager);

    $this->actingAs($manager)->get(route('admin.settings.mail'))->assertOk()->assertDontSee('Send a test email');
    $this->put(route('admin.settings.mail.update'), ['port' => 587])->assertForbidden();
    $this->post(route('admin.settings.mail.test'), ['to' => 'x@example.test'])->assertForbidden();
});

// --- Analytics, verification, hero -----------------------------------------

it('validates the GA4 measurement id', function () {
    $this->actingAs(servicesAdmin())
        ->put(route('admin.settings.analytics.update'), ['ga_measurement_id' => 'UA-12345-1', 'require_consent' => '1'])
        ->assertSessionHasErrors('ga_measurement_id');

    $this->put(route('admin.settings.analytics.update'), ['ga_measurement_id' => 'G-AB12CD34EF', 'require_consent' => '0'])
        ->assertSessionHasNoErrors();

    $settings = app(AnalyticsSettings::class)->refresh();
    expect($settings->ga_measurement_id)->toBe('G-AB12CD34EF')->and($settings->require_consent)->toBeFalse();
});

it('adds the analytics tag to public pages only', function () {
    $settings = app(AnalyticsSettings::class);
    $settings->ga_measurement_id = 'G-AB12CD34EF';
    $settings->save();

    $this->get('/')->assertOk()->assertSee('G-AB12CD34EF')->assertSee('cookie_consent');
    $this->actingAs(servicesAdmin())->get(route('admin.dashboard'))->assertOk()->assertDontSee('G-AB12CD34EF');
});

it('adds no analytics tag without a measurement id', function () {
    $this->get('/')->assertOk()->assertDontSee('googletagmanager');
});

it('renders search console verification tags and rejects whole meta tags', function () {
    $this->actingAs(servicesAdmin())
        ->put(route('admin.settings.seo.update'), ['title_suffix' => ' — Awards', 'google_site_verification' => '<meta name="google-site-verification" content="abc">'])
        ->assertSessionHasErrors('google_site_verification');

    $this->put(route('admin.settings.seo.update'), ['title_suffix' => ' — Awards', 'google_site_verification' => 'abc_DEF-123', 'bing_site_verification' => 'B1NG'])
        ->assertSessionHasNoErrors();

    expect(app(SeoSettings::class)->refresh()->google_site_verification)->toBe('abc_DEF-123');

    $this->get('/')
        ->assertSee('<meta name="google-site-verification" content="abc_DEF-123">', false)
        ->assertSee('<meta name="msvalidate.01" content="B1NG">', false);
});

it('uploads a home hero photo and serves it to the hero section', function () {
    Storage::fake('public');

    $this->actingAs(servicesAdmin())
        ->put(route('admin.settings.branding.update'), [
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 2000, 1200),
            'primary_color' => '#B3261E', 'primary_dark_color' => '#8C1D18', 'ink_color' => '#1A1A1A',
        ])
        ->assertSessionHasNoErrors();

    $path = app(BrandingSettings::class)->refresh()->hero_image;
    Storage::disk('public')->assertExists($path);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('hero.image', Storage::disk('public')->url($path)));
});

it('rejects hero photos that are too small', function () {
    Storage::fake('public');

    $this->actingAs(servicesAdmin())
        ->put(route('admin.settings.branding.update'), [
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 800, 600),
            'primary_color' => '#B3261E', 'primary_dark_color' => '#8C1D18', 'ink_color' => '#1A1A1A',
        ])
        ->assertSessionHasErrors('hero_image');
});

// --- Storage and sitemap ---------------------------------------------------

it('shows the storage status without secrets and probes a disk', function () {
    Storage::fake('s3_private');
    config(['filesystems.disks.s3_private.secret' => 'super-secret-value']);

    $this->actingAs(servicesAdmin())
        ->get(route('admin.settings.storage'))
        ->assertOk()
        ->assertSee('s3_private')
        ->assertDontSee('super-secret-value');

    $this->post(route('admin.settings.storage.test'), ['disk' => 's3_private'])
        ->assertSessionHas('status', 'Storage test passed.')
        ->assertSessionHas('probes', fn (array $probes) => $probes['s3_private']['ok'] === true);

    expect(Storage::disk('s3_private')->allFiles())->toBe([]);
});

it('only probes the disks the app uses', function () {
    $this->actingAs(servicesAdmin())
        ->post(route('admin.settings.storage.test'), ['disk' => 'local'])
        ->assertSessionHasErrors('disk');
});

it('shows the sitemap status and regenerates it', function () {
    $path = storage_path('framework/testing/sitemap-'.uniqid().'.xml');
    $this->app->instance(SitemapStatus::class, new SitemapStatus($path));

    $this->actingAs(servicesAdmin())->get(route('admin.settings.sitemap'))->assertOk()->assertSee('No sitemap yet');

    $this->post(route('admin.settings.sitemap.regenerate'))->assertSessionHas('status');

    $status = new SitemapStatus($path);
    expect($status->exists())->toBeTrue()
        ->and($status->urlCount())->toBeGreaterThan(3)
        ->and($status->sampleUrls())->toContain(url('/'));

    @unlink($path);
});

// --- Dashboard -------------------------------------------------------------

it('shows dashboard widgets with real numbers', function () {
    User::factory()->count(3)->withRole(Role::Photographer)->create();
    ContactMessage::create(['name' => 'Rina', 'email' => 'rina@example.test', 'subject' => 'Where is my receipt?', 'message' => 'Hello']);

    $this->actingAs(servicesAdmin())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Photographers')
        ->assertSee('Where is my receipt?')
        ->assertViewHas('counts', fn (array $counts) => $counts['photographers'] === 3 && $counts['openMessages'] === 1);
});

it('uses SweetAlert confirmations instead of inline confirm()', function () {
    $views = collect(File::allFiles(resource_path('views/admin')))->map(fn ($file) => $file->getContents())->implode("\n");

    expect($views)->not->toContain('confirm(')->and($views)->toContain('data-confirm=');
});
