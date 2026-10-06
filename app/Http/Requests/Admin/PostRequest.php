<?php

namespace App\Http\Requests\Admin;

use App\Models\Post;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PostRequest extends FormRequest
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
        /** @var Post|null $post */
        $post = $this->route('post');
        $fallback = config('app.fallback_locale');

        return [
            'title' => ['required', 'array'],
            "title.{$fallback}" => ['required', 'string', 'max:255'],
            'title.*' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('posts', 'slug')->ignore($post?->id)],
            'excerpt' => ['nullable', 'array'],
            'excerpt.*' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'array'],
            'body.*' => ['nullable', 'string', 'max:500000'],
            'meta_title' => ['nullable', 'array'],
            'meta_title.*' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'array'],
            'meta_description.*' => ['nullable', 'string', 'max:300'],
            // Empty = draft. A future date schedules the post.
            'published_at' => ['nullable', 'date'],
            'cover' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:10240'],
            'remove_cover' => ['boolean'],
            // Comma-separated; "press" lists the post on the press page (Phase 21).
            'tags' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function postData(): array
    {
        $data = collect($this->validated())->except(['cover', 'remove_cover'])->all();

        foreach (['title', 'excerpt', 'body', 'meta_title', 'meta_description'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        $data['published_at'] = filled($data['published_at'] ?? null) ? $data['published_at'] : null;

        $tags = collect(explode(',', (string) ($data['tags'] ?? '')))
            ->map(fn (string $tag) => Str::slug(trim($tag)))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $data['tags'] = $tags === [] ? null : $tags;

        if (blank($data['slug'] ?? null)) {
            unset($data['slug']);
        }

        return $data;
    }
}
