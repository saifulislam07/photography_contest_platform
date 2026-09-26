<?php

use App\Enums\Role;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\CmsPagesSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('shows a published page at /{slug}', function () {
    Page::factory()->create(['title' => ['en' => 'About Us'], 'slug' => 'about', 'body' => ['en' => '<p>Hello</p>']]);

    $this->get('/about')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/CmsPage')
            ->where('page.title', 'About Us')
            ->where('page.body', '<p>Hello</p>')
            ->where('preview', false));
});

it('hides unpublished pages from guests and photographers', function () {
    Page::factory()->draft()->create(['slug' => 'secret']);

    $this->get('/secret')->assertNotFound();
    $this->actingAs(User::factory()->withRole(Role::Photographer)->create())->get('/secret')->assertNotFound();
});

it('lets CMS staff preview unpublished pages, marked noindex', function () {
    Page::factory()->draft()->create(['slug' => 'draft-page']);
    $manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();

    $this->actingAs($manager)
        ->get('/draft-page')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('preview', true)->where('seo.robots', 'noindex, nofollow'));
});

it('404s for unknown paths and odd slugs', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/does-not-exist', '/About', '/a/b', '/../etc']);

it('never lets a page shadow application routes', function () {
    expect(route('blog.index'))->toEndWith('/blog');

    $this->get('/blog')->assertInertia(fn (Assert $page) => $page->component('Public/Blog/Index'));
});

it('seeds the standard pages once', function () {
    $this->seed(CmsPagesSeeder::class);
    Page::where('slug', 'about')->first()->update(['title' => ['en' => 'Edited']]);
    $this->seed(CmsPagesSeeder::class);

    expect(Page::pluck('slug')->sort()->values()->all())
        ->toBe(['about', 'contact', 'fees-and-deadlines', 'privacy', 'refund-policy', 'rules', 'terms'])
        ->and(Page::where('slug', 'about')->value('title'))->toContain('Edited');
});

it('shares published footer pages in order', function () {
    Page::factory()->create(['title' => ['en' => 'Terms'], 'slug' => 'terms', 'show_in_footer' => true, 'sort_order' => 2]);
    Page::factory()->create(['title' => ['en' => 'Privacy'], 'slug' => 'privacy', 'show_in_footer' => true, 'sort_order' => 1]);
    Page::factory()->draft()->create(['slug' => 'hidden', 'show_in_footer' => true]);
    Page::factory()->create(['slug' => 'not-in-footer', 'show_in_footer' => false]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->has('footerPages', 2)
        ->where('footerPages.0.title', 'Privacy')
        ->where('footerPages.1.title', 'Terms'));
});

describe('admin', function () {
    beforeEach(function () {
        $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
    });

    it('creates a page with sanitized body and generated slug', function () {
        $this->actingAs($this->manager)
            ->post(route('admin.pages.store'), [
                'title' => ['en' => 'Judging Process'],
                'body' => ['en' => '<div>How we judge</div><script>alert(1)</script><figure><img src="https://example.com/a.jpg" onerror="x()"></figure>'],
                'template' => 'default',
                'is_published' => '1',
                'show_in_footer' => '0',
            ])
            ->assertSessionHasNoErrors();

        $page = Page::sole();

        expect($page->slug)->toBe('judging-process')
            ->and($page->body)->toContain('<div>How we judge</div>')
            ->and($page->body)->toContain('<img src="https://example.com/a.jpg"')
            ->and($page->body)->not->toContain('script')
            ->and($page->body)->not->toContain('onerror');
    });

    it('rejects reserved and malformed slugs', function (string $slug) {
        $this->actingAs($this->manager)
            ->post(route('admin.pages.store'), ['title' => ['en' => 'X'], 'slug' => $slug, 'template' => 'default'])
            ->assertSessionHasErrors('slug');
    })->with(['admin', 'blog', 'login', 'Has Spaces', 'UPPER', '-leading']);

    it('updates a page', function () {
        $page = Page::factory()->create(['slug' => 'about']);

        $this->actingAs($this->manager)
            ->put(route('admin.pages.update', $page), [
                'title' => ['en' => 'About the Awards'],
                'slug' => 'about',
                'template' => 'legal',
                'meta_description' => ['en' => 'Who we are'],
                'is_published' => '1',
            ])
            ->assertSessionHasNoErrors();

        expect($page->fresh()->title)->toBe('About the Awards')
            ->and($page->fresh()->template->value)->toBe('legal');
    });

    it('forbids finance from managing pages', function () {
        $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();

        $this->actingAs($finance)->get(route('admin.pages.index'))->assertForbidden();
    });
});
