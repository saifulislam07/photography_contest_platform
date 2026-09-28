<?php

use App\Models\CookieConsent;
use App\Models\User;
use App\Services\Privacy\CookieConsentManager;
use App\Settings\AnalyticsSettings;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

it('asks for consent until the visitor chooses', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('cookieConsent', null));

    $this->withUnencryptedCookie('cookie_consent', 'v1.necessary')
        ->get('/')->assertInertia(fn (Assert $page) => $page->where('cookieConsent', ['necessary']));
});

it('stores the choice in a readable cookie and as proof', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->from('/faq')->post(route('cookie-consent.store'), ['analytics' => true, 'marketing' => false]);

    $response->assertRedirect('/faq')
        ->assertPlainCookie('cookie_consent', 'v1.necessary.analytics');

    $record = CookieConsent::query()->sole();
    expect($record->categories)->toBe(['necessary', 'analytics'])
        ->and($record->user_id)->toBe($user->id)
        ->and($record->ip_hash)->not->toBe('127.0.0.1')->toHaveLength(64);
});

it('reads only current-version, known categories', function (string $cookie, ?array $expected) {
    $request = Request::create('/', cookies: ['cookie_consent' => $cookie]);

    expect(app(CookieConsentManager::class)->current($request))->toBe($expected);
})->with([
    'accepted all' => ['v1.necessary.analytics.marketing', ['necessary', 'analytics', 'marketing']],
    'necessary only' => ['v1.necessary', ['necessary']],
    'old version' => ['v0.necessary.analytics', null],
    'garbage' => ['v1.necessary.tracking.<script>', ['necessary']],
    'empty' => ['', null],
]);

it('gates the analytics tag on consent', function () {
    $settings = app(AnalyticsSettings::class);
    $settings->ga_measurement_id = 'G-TEST123';
    $settings->require_consent = true;
    $settings->save();

    // The loader is on the page but only injects gtag.js once the cookie holds "analytics".
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('window.loadAnalytics')
        ->toContain("parts.indexOf('analytics')")
        ->toContain('var requireConsent = true')
        ->not->toContain('<script async src="https://www.googletagmanager.com');

    // Never on admin pages.
    $settings->require_consent = false;
    $settings->save();
    expect($this->get('/login')->getContent())->toContain('G-TEST123');
});

it('validates the choice', function () {
    $this->post(route('cookie-consent.store'), ['analytics' => 'maybe'])->assertSessionHasErrors(['analytics', 'marketing']);
    expect(CookieConsent::query()->count())->toBe(0);
});
