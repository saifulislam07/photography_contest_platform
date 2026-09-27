{{-- Shared by the coupon form and the bulk generator. --}}
@php
    $local = fn ($value) => $value ? $edition->toLocal($value)->format('Y-m-d\TH:i') : null;
@endphp

<x-admin::card title="Discount">
    <div class="grid gap-4 md:grid-cols-3">
        <x-admin::select name="type" label="Type" :options="$types" :value="$coupon->type?->value" required />
        <x-admin::input name="value" label="Value" type="number" step="0.01" min="0" :value="$value" required
            hint="Percent (1–100), amount (e.g. 10 or 12.50) or number of free entries." />
        <x-admin::select name="currency" label="Currency (fixed amount only)" :options="$currencies" :value="$coupon->currency" placeholder="—" />
    </div>
    <div class="mt-4">
        <x-admin::input name="description" label="Internal note" :value="$coupon->description" maxlength="255" />
    </div>
</x-admin::card>

<x-admin::card title="Validity and limits">
    <div class="grid gap-4 md:grid-cols-2">
        <x-admin::input name="starts_at" label="Valid from ({{ $edition->timezone }})" type="datetime-local" :value="$local($coupon->starts_at)" />
        <x-admin::input name="ends_at" label="Valid until ({{ $edition->timezone }})" type="datetime-local" :value="$local($coupon->ends_at)" />
        @unless ($bulk ?? false)
            <x-admin::input name="max_uses" label="Maximum uses in total" type="number" min="1" :value="$coupon->max_uses" hint="Empty = unlimited." />
            <x-admin::input name="max_uses_per_user" label="Maximum uses per photographer" type="number" min="1" :value="$coupon->max_uses_per_user" hint="Empty = unlimited." />
        @endunless
        <x-admin::input name="min_entries" label="Minimum entries in the cart" type="number" min="0" :value="$coupon->min_entries" />
        <x-admin::select name="audience" label="Who can use it" :options="$audiences" :value="$coupon->audience?->value" required />
    </div>
</x-admin::card>

<x-admin::card title="Restrictions">
    <div class="space-y-5">
        <div>
            <p class="mb-2 text-sm font-medium text-gray-800">Categories <span class="font-normal text-gray-500">(none selected = all)</span></p>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($categories as $id => $name)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="category_ids[]" value="{{ $id }}" class="size-4 rounded border-gray-300" @checked(in_array($id, old('category_ids', $coupon->category_ids ?? [])))>
                        {{ $name }}
                    </label>
                @endforeach
            </div>
        </div>
        <x-admin::input name="country_codes_text" label="Countries (ISO codes, comma separated)" :value="old('country_codes_text', implode(', ', $coupon->country_codes ?? []))"
            placeholder="BD, IN" hint="Empty = every country." />
        @error('country_codes.*') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        <x-admin::checkbox name="combinable_with_early_bird" label="Can be combined with early-bird prices" :checked="$coupon->combinable_with_early_bird ?? true" />
        <x-admin::checkbox name="is_active" label="Active" :checked="$coupon->is_active ?? true" />
    </div>
</x-admin::card>
