<?php

use App\Models\Page;
use App\Settings\GeneralSettings;
use App\Settings\SeoSettings;
use Inertia\Testing\AssertableInertia as Assert;

it('builds the home page SEO from settings', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('seo.title', 'International Photography Awards — An international photography contest')
        ->where('seo.description', app(SeoSettings::class)->default_description)
        ->where('seo.canonical', url('/'))
        ->where('seo.type', 'website')
        ->where('seo.siteName', 'International Photography Awards')
        ->where('seo.locale', 'en')
        ->where('seo.twitterCard', 'summary'));
});

it('uses the page title with the suffix and the meta description', function () {
    Page::factory()->create([
        'slug' => 'about',
        'title' => ['en' => 'About'],
        'meta_title' => ['en' => 'About the Awards'],
        'meta_description' => ['en' => 'Who runs the contest'],
    ]);

    $this->get('/about')->assertInertia(fn (Assert $page) => $page
        ->where('seo.title', 'About the Awards — International Photography Awards')
        ->where('seo.description', 'Who runs the contest')
        ->where('seo.canonical', url('/about')));
});

it('falls back to the page body for the description, as plain text', function () {
    Page::factory()->create(['slug' => 'rules', 'title' => ['en' => 'Rules'], 'body' => ['en' => '<p>Read <strong>all</strong> rules.</p>']]);

    $this->get('/rules')->assertInertia(fn (Assert $page) => $page->where('seo.description', 'Read all rules.'));
});

it('renders the meta tags server-side for crawlers', function () {
    Page::factory()->create(['slug' => 'about', 'title' => ['en' => 'About'], 'meta_description' => ['en' => 'Who we are']]);

    $this->get('/about')
        ->assertSee('<title data-inertia="">About — International Photography Awards</title>', false)
        ->assertSee('<meta data-inertia="description" name="description" content="Who we are">', false)
        ->assertSee('<link data-inertia="canonical" rel="canonical" href="'.url('/about').'">', false)
        ->assertSee('<meta data-inertia="og:title" property="og:title" content="About — International Photography Awards">', false)
        ->assertSee('<meta data-inertia="twitter:card" name="twitter:card" content="summary">', false);
});

it('escapes admin-controlled values in the head', function () {
    $settings = app(GeneralSettings::class);
    $settings->site_name = '"><script>alert(1)</script>';
    $settings->tagline = null;
    $settings->save();

    $this->get('/')->assertDontSee('<script>alert(1)</script>', false);
});

it('never lets non-production sites be indexed', function () {
    expect(app()->environment())->toBe('testing');

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('seo.robots', 'noindex, nofollow'));
});

it('allows indexing in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('seo.robots', 'index, follow'));
});

it('marks auth pages noindex and titles them', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page
        ->where('seo.title', 'Log in — International Photography Awards')
        ->where('seo.robots', 'noindex, nofollow'));
});

it('adds hreflang alternates when several locales are enabled', function () {
    config(['contest.locales' => ['en' => 'English', 'bn' => 'বাংলা']]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('seo.alternates.en', url('/').'?lang=en')
        ->where('seo.alternates.bn', url('/').'?lang=bn')
        ->where('seo.alternates.x-default', url('/')));
});
