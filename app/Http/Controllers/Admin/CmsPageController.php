<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PageTemplate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PageRequest;
use App\Models\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

class CmsPageController extends Controller
{
    public function index(): View
    {
        return view('admin::cms.pages.index', ['pages' => Page::query()->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function create(): View
    {
        return view('admin::cms.pages.form', ['page' => new Page(['template' => PageTemplate::Default])]);
    }

    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::create($request->pageData());
        $this->syncOgImage($request, $page);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Page created.');
    }

    public function edit(Page $page): View
    {
        return view('admin::cms.pages.form', ['page' => $page]);
    }

    public function update(PageRequest $request, Page $page): RedirectResponse
    {
        $page->update($request->pageData());
        $this->syncOgImage($request, $page);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Page saved.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        if ($page->og_image) {
            Storage::disk('public')->delete($page->og_image);
        }

        $page->delete();

        return redirect()->route('admin.pages.index')->with('status', 'Page deleted.');
    }

    private function syncOgImage(PageRequest $request, Page $page): void
    {
        if (! $request->hasFile('og_image') && ! $request->boolean('remove_og_image')) {
            return;
        }

        if ($page->og_image) {
            Storage::disk('public')->delete($page->og_image);
        }

        $page->update(['og_image' => $request->file('og_image')?->store('og', 'public') ?: null]);
    }
}
