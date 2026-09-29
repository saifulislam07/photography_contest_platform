<?php

namespace App\Http\Requests\Admin;

use App\Models\Edition;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EditionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks editions.create / editions.update.
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Edition|null $edition */
        $edition = $this->route('edition');

        return [
            'name' => ['required', 'string', 'max:255'],
            'year' => ['required', 'integer', 'between:2000,2100', Rule::unique('editions', 'year')->ignore($edition?->id)],
            'timezone' => ['required', 'timezone:all'],
            'default_currency' => ['required', Rule::in(config('contest.currencies'))],
            'settings' => ['array'],
            'settings.entries_editable_after_submission' => ['boolean'],
            'settings.minimum_age' => ['nullable', 'integer', 'between:0,100'],
            'settings.youth_min_age' => ['nullable', 'integer', 'between:0,25'],
            'settings.youth_max_age' => ['nullable', 'integer', 'between:0,25', 'gte:settings.youth_min_age'],
            'settings.allow_currency_switch' => ['boolean'],
            'settings.show_scores_in_results' => ['boolean'],
            'settings.participation_certificates' => ['boolean'],
            'settings.allow_multiple_awards' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'default_currency' => 'currency',
            'settings.minimum_age' => 'minimum age',
            'settings.youth_min_age' => 'youth minimum age',
            'settings.youth_max_age' => 'youth maximum age',
        ];
    }
}
