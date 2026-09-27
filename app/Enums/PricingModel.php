<?php

namespace App\Enums;

/**
 * How a fee tier prices the entries of one category.
 *
 * Price keys per currency (minor units): first_entry, additional_entry,
 * bundle_size, bundle_price.
 */
enum PricingModel: string
{
    /** Every entry costs first_entry. */
    case PerEntry = 'per_entry';
    /** Per category: the first entry costs first_entry, each further one additional_entry. */
    case PerCategoryFirstPlusAdditional = 'per_category_first_plus_additional';
    /** Per category: each full group of bundle_size entries costs bundle_price; the rest first_entry each. */
    case Bundle = 'bundle';

    public function label(): string
    {
        return match ($this) {
            self::PerEntry => 'Same price per entry',
            self::PerCategoryFirstPlusAdditional => 'First entry + additional entries (per category)',
            self::Bundle => 'Bundles (per category)',
        };
    }

    /**
     * Price keys this model uses.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        return match ($this) {
            self::PerEntry => ['first_entry'],
            self::PerCategoryFirstPlusAdditional => ['first_entry', 'additional_entry'],
            self::Bundle => ['first_entry', 'bundle_size', 'bundle_price'],
        };
    }
}
