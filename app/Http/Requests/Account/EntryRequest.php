<?php

namespace App\Http\Requests\Account;

use App\Data\EntryData;
use App\Enums\AiDeclaration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shape of the entry form. Business rules (limits, ownership, phase…) are checked
 * by App\Actions\Entries\EntryRules.
 */
class EntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
            'statement' => ['nullable', 'string', 'max:3000'],
            'ai_declaration' => ['required', Rule::enum(AiDeclaration::class)],
            'editing_declaration_accepted' => ['boolean'],
            'images' => ['array', 'max:20'],
            'images.*.upload_id' => ['required', 'uuid'],
            'images.*.title' => ['nullable', 'string', 'max:200'],
            'images.*.caption' => ['nullable', 'string', 'max:1000'],
            'images.*.location' => ['nullable', 'string', 'max:200'],
            'images.*.taken_at' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            // "Save and add to cart" instead of "Save draft".
            'add_to_cart' => ['boolean'],
        ];
    }

    public function toData(): EntryData
    {
        return EntryData::fromArray($this->validated());
    }
}
