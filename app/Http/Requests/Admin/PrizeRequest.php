<?php

namespace App\Http\Requests\Admin;

use App\Models\Edition;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks categories.* permissions.
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Edition $edition */
        $edition = $this->route('edition');
        $fallback = config('app.fallback_locale');

        return [
            // Must be a category of THIS edition; empty = overall prize.
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('edition_id', $edition->id)],
            'title' => ['required', 'array'],
            "title.{$fallback}" => ['required', 'string', 'max:255'],
            'title.*' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'array'],
            'description.*' => ['nullable', 'string', 'max:20000'],
            'rank' => ['required', 'integer', 'between:1,100'],
            // Major units with up to 2 decimals, e.g. 1500 or 1500.50.
            'cash_amount' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'currency' => ['nullable', 'required_with:cash_amount', Rule::in(config('contest.currencies'))],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'sponsor_id' => ['nullable', 'integer', Rule::exists('sponsors', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title.'.config('app.fallback_locale') => 'title',
            'category_id' => 'category',
            'cash_amount' => 'cash amount',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['cash_amount.regex' => 'Enter an amount like 1500 or 1500.50.'];
    }

    /**
     * Validated attributes ready for Prize::fill(), with cash converted to minor units.
     *
     * @return array<string, mixed>
     */
    public function prizeData(): array
    {
        $data = $this->validated();

        foreach (['title', 'description'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        $data['cash_amount'] = filled($data['cash_amount'] ?? null) ? self::toMinorUnits((string) $data['cash_amount']) : null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    /**
     * "1500.5" → 150050 without floating point.
     */
    public static function toMinorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
