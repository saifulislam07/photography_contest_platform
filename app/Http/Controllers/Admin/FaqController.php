<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FaqController extends Controller
{
    public function index(): View
    {
        return view('admin::cms.faqs.index', ['faqs' => Faq::query()->ordered()->get()]);
    }

    public function create(): View
    {
        return view('admin::cms.faqs.form', ['faq' => new Faq(['is_published' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $faq = new Faq($this->validated($request));
        $faq->sort_order = (int) Faq::query()->max('sort_order') + 1;
        $faq->save();

        return redirect()->route('admin.faqs.index')->with('status', 'FAQ created.');
    }

    public function edit(Faq $faq): View
    {
        return view('admin::cms.faqs.form', ['faq' => $faq]);
    }

    public function update(Request $request, Faq $faq): RedirectResponse
    {
        $faq->update($this->validated($request));

        return redirect()->route('admin.faqs.index')->with('status', 'FAQ saved.');
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->route('admin.faqs.index')->with('status', 'FAQ deleted.');
    }

    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::exists('faqs', 'id')],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['ids'] as $position => $id) {
                Faq::query()->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $fallback = config('app.fallback_locale');

        $data = $request->validate([
            'question' => ['required', 'array'],
            "question.{$fallback}" => ['required', 'string', 'max:500'],
            'question.*' => ['nullable', 'string', 'max:500'],
            'answer' => ['required', 'array'],
            "answer.{$fallback}" => ['required', 'string', 'max:50000'],
            'answer.*' => ['nullable', 'string', 'max:50000'],
            'group' => ['nullable', 'array'],
            'group.*' => ['nullable', 'string', 'max:100'],
            'is_published' => ['boolean'],
        ], [], ["question.{$fallback}" => 'question', "answer.{$fallback}" => 'answer']);

        foreach (['question', 'answer', 'group'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        return $data;
    }
}
