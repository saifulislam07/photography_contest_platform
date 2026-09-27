<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TermsType;
use App\Http\Controllers\Controller;
use App\Models\TermsVersion;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Versioned terms / privacy / rules. Drafts can be edited; published versions are
 * read-only (acceptances point at them) — publish a new version instead.
 */
class TermsVersionController extends Controller
{
    public function index(): View
    {
        return view('admin::terms.index', [
            'groups' => collect(TermsType::cases())->map(fn (TermsType $type) => [
                'type' => $type,
                'versions' => TermsVersion::query()->where('type', $type)->withCount('acceptances')
                    ->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')->get(),
            ]),
        ]);
    }

    public function create(Request $request): View
    {
        $type = TermsType::tryFrom((string) $request->query('type')) ?? TermsType::Terms;
        $previous = TermsVersion::query()->published()->where('type', $type)->latest('published_at')->first();

        return view('admin::terms.form', ['version' => new TermsVersion([
            'type' => $type,
            // Start from the current text so admins edit rather than retype.
            'body' => $previous?->getTranslations('body') ?? [],
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $version = TermsVersion::create($this->validated($request));

        return redirect()->route('admin.terms.edit', $version)->with('status', 'Draft saved. Publish it when ready.');
    }

    public function edit(TermsVersion $term): View
    {
        return view('admin::terms.form', ['version' => $term]);
    }

    public function update(Request $request, TermsVersion $term): RedirectResponse
    {
        abort_if($term->published_at !== null, 403, 'Published versions cannot be changed.');

        $term->update($this->validated($request, $term));

        return back()->with('status', 'Draft saved.');
    }

    public function publish(TermsVersion $term): RedirectResponse
    {
        abort_if($term->published_at !== null, 403, 'Already published.');

        $term->forceFill(['published_at' => now()])->save();

        return redirect()->route('admin.terms.index')->with('status', "{$term->type->label()} {$term->version} published."
            .($term->requires_reacceptance ? ' Users will be asked to accept it.' : ''));
    }

    public function destroy(TermsVersion $term): RedirectResponse
    {
        abort_if($term->published_at !== null, 403, 'Published versions cannot be deleted.');

        $term->delete();

        return redirect()->route('admin.terms.index')->with('status', 'Draft deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?TermsVersion $current = null): array
    {
        $fallback = config('app.fallback_locale');

        $data = $request->validate([
            'type' => ['required', Rule::enum(TermsType::class)],
            'version' => [
                'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('terms_versions')->where('type', $request->input('type'))->ignore($current?->id),
            ],
            'body' => ['required', 'array'],
            "body.{$fallback}" => ['required', 'string', 'max:500000'],
            'body.*' => ['nullable', 'string', 'max:500000'],
            'summary' => ['nullable', 'array'],
            'summary.*' => ['nullable', 'string', 'max:1000'],
            'requires_reacceptance' => ['boolean'],
        ], [], ["body.{$fallback}" => 'text']);

        foreach (['body', 'summary'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        return $data;
    }
}
