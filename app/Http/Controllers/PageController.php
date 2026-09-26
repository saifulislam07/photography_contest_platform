<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves CMS pages at /{slug}. Registered as the route fallback, so every real
 * route wins and unknown paths still end in a 404.
 */
class PageController extends Controller
{
    public function show(Request $request): Response
    {
        $slug = trim($request->path(), '/');

        abort_unless((bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug), 404);

        $page = Page::query()->where('slug', $slug)->first();

        abort_if($page === null, 404);

        // Unpublished pages are visible only to CMS staff, as a preview.
        $user = $request->user();
        $preview = ! $page->is_published;
        abort_if($preview && ! ($user instanceof User && $user->can('cms.view')), 404);

        seo()->title($page->meta_title ?: $page->title)
            ->description($page->meta_description ?: $page->body)
            ->image($page->ogImageUrl())
            ->noindex($preview);

        return Inertia::render('Public/CmsPage', [
            'page' => [
                'title' => $page->title,
                'body' => $page->body,
                'template' => $page->template->value,
                'updatedAt' => $page->updated_at?->toIso8601ZuluString(),
            ],
            'preview' => $preview,
        ]);
    }
}
