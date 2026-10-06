<?php

namespace App\Console\Commands;

use App\Models\Page;
use App\Models\Post;
use App\Models\TermsVersion;
use App\Services\Gallery\WinnersGallery;
use App\Services\PublicCategories;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

#[Signature('sitemap:generate {--path= : Output file (default public/sitemap.xml)}')]
#[Description('Write sitemap.xml with published pages, posts, categories and public edition pages (scheduled daily)')]
class GenerateSitemap extends Command
{
    /**
     * Static public routes, added when they exist (later phases register them).
     */
    private const STATIC_ROUTES = [
        'home' => 1.0,
        'categories.index' => 0.9,
        'prizes' => 0.8,
        'jury' => 0.7,
        'fees' => 0.8,
        'faq' => 0.6,
        'contact' => 0.4,
        'blog.index' => 0.6,
        'sponsors' => 0.5,
        'press' => 0.5,
    ];

    public function handle(PublicCategories $categories, WinnersGallery $gallery): int
    {
        $sitemap = Sitemap::create();

        foreach (self::STATIC_ROUTES as $name => $priority) {
            if (Route::has($name)) {
                $sitemap->add(Url::create(route($name))->setPriority($priority));
            }
        }

        // A route may own a page's slug (e.g. /contact, /fees-and-deadlines use the page as their intro).
        $routeOwned = ['contact', 'fees-and-deadlines', 'terms', 'privacy', 'rules'];

        // Legal texts (versioned, or their CMS fallback) live on their own routes.
        foreach (['terms', 'privacy', 'rules'] as $type) {
            $exists = TermsVersion::query()->published()->where('type', $type)->exists()
                || Page::query()->published()->where('slug', $type)->exists();

            if ($exists) {
                $sitemap->add(Url::create(route('legal.show', $type))->setPriority(0.3));
            }
        }

        Page::query()->published()->whereNotIn('slug', $routeOwned)->orderBy('id')->each(
            fn (Page $page) => $sitemap->add(Url::create($page->url())->setLastModificationDate($page->updated_at ?? now())->setPriority(0.5))
        );

        Post::query()->published()->orderBy('id')->each(
            fn (Post $post) => $sitemap->add(
                Url::create(route('blog.show', $post->slug))->setLastModificationDate($post->updated_at ?? now())->setPriority(0.5)
            )
        );

        foreach ($categories->categories() as $category) {
            $sitemap->add(Url::create(route('categories.show', $category->slug))->setPriority(0.7));
        }

        // Winners gallery (Phase 21): published editions only.
        if ($gallery->hasWinners()) {
            $sitemap->add(Url::create(route('winners'))->setPriority(0.8));
            $sitemap->add(Url::create(route('winners.archive'))->setPriority(0.6));
        }

        foreach ($gallery->publishedEditions() as $edition) {
            $showcase = $gallery->showcase($edition);
            $sitemap->add(Url::create($showcase['edition']['url'])->setPriority(0.8));

            foreach ($showcase['categories'] as $category) {
                $sitemap->add(Url::create($category['url'])->setPriority(0.6));
            }

            foreach ($gallery->galleryEntries($edition) as $entry) {
                $sitemap->add(Url::create(route('winners.entry', [$edition->year, $entry->code]))->setPriority(0.5));
            }
        }

        $path = $this->option('path') ?: public_path('sitemap.xml');
        $sitemap->writeToFile($path);

        $this->info('Sitemap written to '.$path.' ('.count($sitemap->getTags()).' URLs).');

        return self::SUCCESS;
    }
}
