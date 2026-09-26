<?php

use App\Models\Page;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

it('uses English by default and shares the enabled locales', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('locale', 'en')
        ->where('locales', ['en' => 'English'])
        ->has('translations'));

    // One locale → the switcher renders nothing (it checks count > 1).
    expect(config('contest.locales'))->toHaveCount(1);
});

it('switches to an enabled locale and remembers it', function () {
    config(['contest.locales' => ['en' => 'English', 'bn' => 'বাংলা']]);

    $this->post(route('locale.update'), ['locale' => 'bn'])->assertRedirect();

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('locale', 'bn'));
});

it('rejects locales that are not enabled', function () {
    $this->post(route('locale.update'), ['locale' => 'fr'])->assertSessionHasErrors('locale');

    $this->get('/?lang=fr')->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
});

it('picks the browser language when enabled', function () {
    config(['contest.locales' => ['en' => 'English', 'bn' => 'বাংলা']]);

    $this->withHeader('Accept-Language', 'bn-BD,bn;q=0.9,en;q=0.5')
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'bn'));
});

it('shares UI strings from lang/{locale}.json', function () {
    config(['contest.locales' => ['en' => 'English', 'bn' => 'বাংলা']]);
    File::put(lang_path('bn.json'), json_encode(['Log in' => 'লগ ইন']));

    try {
        $this->get('/?lang=bn')->assertInertia(fn (Assert $page) => $page->where('translations.Log in', 'লগ ইন'));
    } finally {
        File::delete(lang_path('bn.json'));
    }
});

it('returns translatable model content in the active locale with English fallback', function () {
    $page = Page::factory()->create(['title' => ['en' => 'About', 'bn' => 'আমাদের সম্পর্কে']]);

    app()->setLocale('bn');
    expect($page->title)->toBe('আমাদের সম্পর্কে');

    app()->setLocale('fr');
    expect($page->title)->toBe('About');
});
