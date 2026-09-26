<?php

use App\Models\Page;
use App\Models\Post;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->sitemapPath = storage_path('framework/testing/sitemap-test.xml');
    File::ensureDirectoryExists(dirname($this->sitemapPath));
});

afterEach(function () {
    File::delete($this->sitemapPath);
});

it('lists only published pages and posts in the sitemap', function () {
    Page::factory()->create(['slug' => 'about']);
    Page::factory()->draft()->create(['slug' => 'secret-draft']);
    $post = Post::factory()->create();
    $draftPost = Post::factory()->draft()->create();
    $scheduledPost = Post::factory()->scheduled()->create();

    $this->artisan('sitemap:generate', ['--path' => $this->sitemapPath])->assertSuccessful();

    $xml = File::get($this->sitemapPath);

    expect($xml)->toContain('<loc>'.url('/').'</loc>')
        ->toContain('<loc>'.url('/about').'</loc>')
        ->toContain('<loc>'.route('blog.index').'</loc>')
        ->toContain('<loc>'.route('blog.show', $post->slug).'</loc>')
        ->not->toContain('secret-draft')
        ->not->toContain($draftPost->slug)
        ->not->toContain($scheduledPost->slug);
});

it('is scheduled daily', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('sitemap:generate');
});

it('blocks all crawling outside production', function () {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText("User-agent: *\nDisallow: /\n", false);
});

it('allows public pages and points to the sitemap in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $body = $this->get('/robots.txt')->assertOk()->getContent();

    expect($body)->toContain('Allow: /')
        ->toContain('Disallow: /admin')
        ->toContain('Disallow: /judge')
        ->toContain('Sitemap: '.url('sitemap.xml'))
        ->not->toContain("Disallow: /\n");
});
