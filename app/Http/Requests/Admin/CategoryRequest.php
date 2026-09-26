<?php

namespace App\Http\Requests\Admin;

use App\Enums\CategoryType;
use App\Enums\ColorMode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks categories.create / categories.update.
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fallback = config('app.fallback_locale');

        return [
            'name' => ['required', 'array'],
            "name.{$fallback}" => ['required', 'string', 'max:255'],
            'name.*' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'array'],
            'description.*' => ['nullable', 'string', 'max:100000'],
            'rules' => ['nullable', 'array'],
            'rules.*' => ['nullable', 'string', 'max:100000'],
            'type' => ['required', Rule::enum(CategoryType::class)],
            // Series need both bounds; for single-image categories they are dropped.
            'series_min_images' => ['exclude_unless:type,series', 'required', 'integer', 'between:2,20'],
            'series_max_images' => ['exclude_unless:type,series', 'required', 'integer', 'gte:series_min_images', 'max:20'],
            'max_entries_per_user' => ['required', 'integer', 'between:1,100'],
            'allowed_mimes' => ['required', 'array', 'min:1'],
            'allowed_mimes.*' => ['string', Rule::in(array_keys(config('contest.upload_mimes')))],
            'min_long_edge_px' => ['required', 'integer', 'between:200,20000'],
            'max_long_edge_px' => ['nullable', 'integer', 'gte:min_long_edge_px', 'max:50000'],
            'max_file_mb' => ['required', 'integer', 'between:1,200'],
            'color_mode' => ['required', Rule::enum(ColorMode::class)],
            'allows_ai_assisted' => ['boolean'],
            'is_youth' => ['boolean'],
            'is_active' => ['boolean'],
            'cover' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:10240'],
            'remove_cover' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'series_min_images.required' => 'A series category needs a minimum number of images.',
            'series_max_images.required' => 'A series category needs a maximum number of images.',
            'series_max_images.gte' => 'The maximum must be at least the minimum number of images.',
            'max_long_edge_px.gte' => 'The maximum long edge must be at least the minimum long edge.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name.'.config('app.fallback_locale') => 'name',
            'allowed_mimes' => 'file types',
            'min_long_edge_px' => 'minimum long edge',
            'max_long_edge_px' => 'maximum long edge',
            'max_file_mb' => 'maximum file size',
        ];
    }

    /**
     * Validated attributes ready for Category::fill() (translations without empty locales).
     *
     * @return array<string, mixed>
     */
    public function categoryData(): array
    {
        $data = collect($this->validated())->except(['cover', 'remove_cover'])->all();

        foreach (['name', 'description', 'rules'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        $data['allowed_mimes'] = array_values(array_unique($data['allowed_mimes']));

        return $data;
    }
}
