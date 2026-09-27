<?php

namespace App\Http\Requests\Admin;

use App\Data\Money;
use App\Enums\CouponAudience;
use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Edition;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One coupon, or (with `bulk`) the template for a batch of generated codes.
 */
class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks coupons.* permissions.
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('code')) {
            $this->merge(['code' => Coupon::normalize((string) $this->input('code'))]);
        }

        $this->merge([
            'country_codes' => collect(preg_split('/[\s,]+/', (string) $this->input('country_codes_text', '')) ?: [])
                ->filter()->map(fn ($code) => strtoupper((string) $code))->unique()->values()->all(),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Edition $edition */
        $edition = $this->route('edition');
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');
        $bulk = $this->routeIs('admin.editions.coupons.bulk.store');

        return [
            'code' => $bulk ? ['prohibited'] : ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CouponType::class)],
            'value' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'currency' => ['nullable', 'required_if:type,fixed', Rule::in(Money::currencies())],
            'max_uses' => $bulk ? ['prohibited'] : ['nullable', 'integer', 'min:1'],
            'max_uses_per_user' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'min_entries' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', Rule::exists('categories', 'id')->where('edition_id', $edition->id)],
            'country_codes' => ['array'],
            'country_codes.*' => ['string', 'size:2', Rule::in(array_keys((array) config('countries')))],
            'audience' => ['required', Rule::enum(CouponAudience::class)],
            'combinable_with_early_bird' => ['boolean'],
            'is_active' => ['boolean'],
            // Bulk generation only
            'count' => $bulk ? ['required', 'integer', 'between:1,5000'] : ['prohibited'],
            'prefix' => $bulk ? ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9]*$/'] : ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('type') === CouponType::Percent->value && (float) $this->input('value') > 100) {
                $validator->errors()->add('value', __('A percentage cannot be more than 100.'));
            }
        });
    }

    /**
     * Attributes for the model (dates in the edition timezone → UTC, value in minor units for fixed).
     *
     * @return array<string, mixed>
     */
    public function couponAttributes(Edition $edition): array
    {
        $data = $this->validated();
        $type = CouponType::from($data['type']);
        $toUtc = fn (?string $value) => $value ? CarbonImmutable::parse($value, $edition->timezone)->utc() : null;

        return [
            'code' => $data['code'] ?? null,
            'description' => $data['description'] ?? null,
            'type' => $type,
            'value' => $type === CouponType::Fixed
                ? Money::fromMajor((string) $data['value'], (string) $data['currency'])->amount
                : (int) $data['value'],
            'currency' => $type === CouponType::Fixed ? $data['currency'] : null,
            'max_uses' => $data['max_uses'] ?? null,
            'max_uses_per_user' => $data['max_uses_per_user'] ?? null,
            'starts_at' => $toUtc($data['starts_at'] ?? null),
            'ends_at' => $toUtc($data['ends_at'] ?? null),
            'min_entries' => (int) ($data['min_entries'] ?? 0),
            'category_ids' => array_map('intval', $data['category_ids'] ?? []) ?: null,
            'country_codes' => $data['country_codes'] ?: null,
            'audience' => CouponAudience::from($data['audience']),
            'combinable_with_early_bird' => $this->boolean('combinable_with_early_bird'),
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
