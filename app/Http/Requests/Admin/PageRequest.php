<?php

namespace App\Http\Requests\Admin;

use App\Enums\PageTemplate;
use App\Models\Page;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks cms.* permissions.
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Page|null $page */
        $page = $this->route('page');
        $fallback = config('app.fallback_locale');

        return [
            'title' => ['required', 'array'],
            "title.{$fallback}" => ['required', 'string', 'max:255'],
            'title.*' => ['nullable', 'string', 'max:255'],
            // Pages live at /{slug}; they may not shadow application routes.
            'slug' => [
                'nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(config('contest.reserved_slugs')),
                Rule::unique('pages', 'slug')->ignore($page?->id),
            ],
            'body' => ['nullable', 'array'],
            'body.*' => ['nullable', 'string', 'max:500000'],
            'template' => ['required', Rule::enum(PageTemplate::class)],
            'meta_title' => ['nullable', 'array'],
            'meta_title.*' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'array'],
            'meta_description.*' => ['nullable', 'string', 'max:300'],
            'og_image' => ['nullable', 'image', 'mimes:jpeg,png', 'max:5120'],
            'remove_og_image' => ['boolean'],
            'is_published' => ['boolean'],
            'show_in_footer' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'Use lowercase letters, numbers and single dashes only.',
            'slug.not_in' => 'This address is used by the application. Choose another slug.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pageData(): array
    {
        $data = collect($this->validated())->except(['og_image', 'remove_og_image'])->all();

        foreach (['title', 'body', 'meta_title', 'meta_description'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        if (blank($data['slug'] ?? null)) {
            unset($data['slug']); // generated from the title on create, kept on update
        }

        return $data;
    }
}
