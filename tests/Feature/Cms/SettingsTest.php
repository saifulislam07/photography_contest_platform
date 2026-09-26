<?php

use App\Enums\Role;
use App\Models\User;
use App\Settings\BrandingSettings;
use App\Settings\GeneralSettings;
use App\Settings\SeoSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function settingsAdmin(): User
{
    return User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();
}

it('loads the default settings from the settings migration', function () {
    $general = app(GeneralSettings::class);
    $branding = app(BrandingSettings::class);

    expect($general->site_name)->toBe('International Photography Awards')
        ->and($general->social_links)->toBe([])
        ->and(app(SeoSettings::class)->title_suffix)->toBe(' — International Photography Awards')
        ->and($branding->primary_color)->toBe('#C8102E');
});

it('saves and reloads general settings', function () {
    $this->actingAs(settingsAdmin())
        ->put(route('admin.settings.general.update'), [
            'site_name' => 'Dhaka Photo Prize',
            'tagline' => 'Light of Bengal',
            'support_email' => 'help@photoprize.test',
            'press_email' => '',
            'social_links' => ['instagram' => 'https://instagram.com/photoprize', 'facebook' => '', 'myspace' => 'https://x.test'],
        ])
        ->assertSessionHasNoErrors();

    $settings = app(GeneralSettings::class)->refresh();

    expect($settings->site_name)->toBe('Dhaka Photo Prize')
        ->and($settings->tagline)->toBe('Light of Bengal')
        ->and($settings->press_email)->toBeNull()
        ->and($settings->social_links)->toBe(['instagram' => 'https://instagram.com/photoprize'])
        ->and($settings->socialLinks())->toBe(['instagram' => 'https://instagram.com/photoprize']);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('app.name', 'Dhaka Photo Prize')
        ->where('app.socialLinks.instagram', 'https://instagram.com/photoprize'));
});

it('validates general settings', function () {
    $this->actingAs(settingsAdmin())
        ->put(route('admin.settings.general.update'), [
            'site_name' => '',
            'support_email' => 'not-an-email',
            'social_links' => ['instagram' => 'javascript:alert(1)'],
        ])
        ->assertSessionHasErrors(['site_name', 'support_email', 'social_links.instagram']);
});

it('saves SEO settings with a default share image', function () {
    Storage::fake('public');

    $this->actingAs(settingsAdmin())
        ->put(route('admin.settings.seo.update'), [
            'title_suffix' => ' | Photo Prize',
            'default_description' => 'The best photo contest.',
            'default_og_image' => UploadedFile::fake()->image('og.jpg', 1200, 630),
        ])
        ->assertSessionHasNoErrors();

    $seo = app(SeoSettings::class)->refresh();

    expect($seo->title_suffix)->toBe(' | Photo Prize')
        ->and($seo->default_og_image)->toStartWith('seo/');
    Storage::disk('public')->assertExists($seo->default_og_image);
});

it('saves branding colours and rejects invalid colours and SVG logos', function () {
    Storage::fake('public');

    $this->actingAs(settingsAdmin())
        ->put(route('admin.settings.branding.update'), [
            'primary_color' => '#112233',
            'primary_dark_color' => '#001122',
            'ink_color' => '#000000',
            'logo' => UploadedFile::fake()->image('logo.png', 400, 100),
        ])
        ->assertSessionHasNoErrors();

    $branding = app(BrandingSettings::class)->refresh();
    expect($branding->primary_color)->toBe('#112233')->and($branding->logo)->toStartWith('branding/');

    $this->get('/')->assertSee('--color-accent:#112233', false);

    $this->actingAs(settingsAdmin())
        ->put(route('admin.settings.branding.update'), [
            'primary_color' => 'red;}</style><script>',
            'primary_dark_color' => '#001122',
            'ink_color' => '#000000',
            'logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ])
        ->assertSessionHasErrors(['primary_color', 'logo']);
});

it('lets contest managers view settings but not change them', function () {
    $manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();

    $this->actingAs($manager)->get(route('admin.settings.general'))->assertOk();
    $this->actingAs($manager)
        ->put(route('admin.settings.general.update'), ['site_name' => 'Hacked', 'support_email' => 'a@b.test'])
        ->assertForbidden();
});

it('hides settings from finance', function () {
    $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();

    $this->actingAs($finance)->get(route('admin.settings.general'))->assertForbidden();
});
