<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public blog / news. Only published (not draft, not scheduled) posts are visible.
 * Phase 6 designs these pages.
 */
class BlogController extends Controller
{
    public function index(): Response
    {
        seo()->title(__('News'));

        $posts = Post::query()->published()->with('media')->latest('published_at')->paginate(12);

        return Inertia::render('Public/Blog/Index', [
            'posts' => $posts->through(fn (Post $post) => [
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => $post->excerpt,
                'publishedAt' => $post->published_at?->toIso8601ZuluString(),
                'coverUrl' => $post->getFirstMediaUrl(Post::COVER, 'card') ?: null,
            ]),
        ]);
    }

    public function show(string $slug): Response
    {
        $post = Post::query()->published()->where('slug', $slug)->with(['author', 'media'])->firstOrFail();

        seo()->title($post->meta_title ?: $post->title)
            ->description($post->meta_description ?: ($post->excerpt ?: $post->body))
            ->image($post->getFirstMediaUrl(Post::COVER, 'og') ?: null)
            ->type('article')
            ->publishedTime($post->published_at?->toIso8601ZuluString());

        return Inertia::render('Public/Blog/Show', [
            'post' => [
                'title' => $post->title,
                'body' => $post->body,
                'excerpt' => $post->excerpt,
                'publishedAt' => $post->published_at?->toIso8601ZuluString(),
                'author' => $post->author?->name,
                'coverUrl' => $post->getFirstMediaUrl(Post::COVER) ?: null,
            ],
        ]);
    }
}
