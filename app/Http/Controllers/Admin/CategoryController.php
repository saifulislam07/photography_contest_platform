<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CategoryType;
use App\Enums\ColorMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Models\Edition;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Categories of one edition (routes are scoped: /admin/editions/{edition}/categories).
 */
class CategoryController extends Controller
{
    public function index(Edition $edition): View
    {
        return view('admin::categories.index', [
            'edition' => $edition,
            'categories' => $edition->categories()->withCount('prizes')->get(),
        ]);
    }

    public function create(Edition $edition): View
    {
        $defaults = config('contest.category_defaults');

        return view('admin::categories.form', [
            'edition' => $edition,
            'category' => new Category([
                'type' => CategoryType::Single,
                'color_mode' => ColorMode::Any,
                'is_active' => true,
                ...$defaults,
            ]),
        ]);
    }

    public function store(CategoryRequest $request, Edition $edition): RedirectResponse
    {
        $category = new Category($request->categoryData());
        $category->edition_id = $edition->id;
        $category->sort_order = (int) $edition->categories()->max('sort_order') + 1;
        $category->save();

        $this->syncCover($request, $category);

        return redirect()->route('admin.editions.categories.index', $edition)->with('status', 'Category created.');
    }

    public function edit(Edition $edition, Category $category): View
    {
        return view('admin::categories.form', ['edition' => $edition, 'category' => $category]);
    }

    public function update(CategoryRequest $request, Edition $edition, Category $category): RedirectResponse
    {
        $category->fill($request->categoryData())->save();

        $this->syncCover($request, $category);

        return redirect()->route('admin.editions.categories.index', $edition)->with('status', 'Category updated.');
    }

    public function destroy(Edition $edition, Category $category): RedirectResponse
    {
        // Phase 9: refuse when the category already has entries.
        $category->delete();

        return redirect()->route('admin.editions.categories.index', $edition)->with('status', 'Category and its prizes deleted.');
    }

    /**
     * Persist a drag-and-drop order: {"ids": [3, 1, 2]}.
     */
    public function reorder(Request $request, Edition $edition): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->where('edition_id', $edition->id)],
        ]);

        DB::transaction(function () use ($data, $edition) {
            foreach ($data['ids'] as $position => $id) {
                Category::query()->where('edition_id', $edition->id)->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        activity('categories')->performedOn($edition)->event('reordered')->withProperties(['ids' => $data['ids']])->log('Categories reordered');

        return response()->json(['ok' => true]);
    }

    private function syncCover(CategoryRequest $request, Category $category): void
    {
        if ($request->hasFile('cover')) {
            $category->addMediaFromRequest('cover')->toMediaCollection(Category::COVER);
        } elseif ($request->boolean('remove_cover')) {
            $category->clearMediaCollection(Category::COVER);
        }
    }
}
