<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\PublicCategories;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LOCAL ONLY (registered when APP_ENV=local): try <PhotoUploader> against the
 * configured bucket before the entry builder exists. Phase 9 removes this.
 */
class UploadPlaygroundController extends Controller
{
    public function __invoke(PublicCategories $categories): Response
    {
        seo()->title('Upload test')->noindex();

        return Inertia::render('User/UploadPlayground', [
            'categories' => $categories->categories()->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'rules' => $category->uploadRules()->toArray(),
            ])->values(),
            'acceptsSubmissions' => current_edition()?->acceptsSubmissions() ?? false,
        ]);
    }
}
