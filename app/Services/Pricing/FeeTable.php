<?php

namespace App\Services\Pricing;

use App\Data\Money;
use App\Enums\PricingModel;
use App\Models\Edition;
use App\Models\FeeTier;

/**
 * The public Fees & Deadlines table: per price period, the default fee and any
 * category-specific fees, described in words for each currency.
 */
class FeeTable
{
    public function __construct(private readonly CurrencyResolver $currencies)
    {
        //
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function for(Edition $edition): ?array
    {
        $tiers = $edition->feeTiers()->with('category')->get();

        if ($tiers->isEmpty()) {
            return null;
        }

        $edition->loadMissing('phaseWindows');
        $windows = $edition->phaseWindows->values();

        $rows = [];
        foreach (FeeTier::PHASES as $phase) {
            $phaseTiers = $tiers->filter(fn (FeeTier $tier) => $tier->phase === $phase);
            if ($phaseTiers->isEmpty()) {
                continue;
            }

            $index = $windows->search(fn ($window) => $window->phase === $phase);
            $window = $index === false ? null : $windows->get($index);
            $next = $index === false ? null : $windows->get($index + 1);

            $rows[] = [
                'phase' => $phase->value,
                'label' => __($phase->label()),
                'startsAt' => $window?->starts_at->toIso8601ZuluString(),
                'endsAt' => $next?->starts_at->toIso8601ZuluString(),
                'tiers' => $phaseTiers
                    ->sortBy(fn (FeeTier $tier) => $tier->category_id === null ? '' : (string) $tier->category?->name)
                    ->map(fn (FeeTier $tier) => [
                        'category' => $tier->category?->name,
                        'prices' => collect($this->currencies->available())
                            ->filter(fn (string $currency) => $tier->supportsCurrency($currency))
                            ->mapWithKeys(fn (string $currency) => [$currency => $this->describe($tier, $currency)])
                            ->all(),
                    ])->values()->all(),
            ];
        }

        return $rows;
    }

    public function describe(FeeTier $tier, string $currency): string
    {
        $first = $tier->price($currency, 'first_entry')->format();

        return match ($tier->pricing_model) {
            PricingModel::PerEntry => __(':price per entry', ['price' => $first]),
            PricingModel::PerCategoryFirstPlusAdditional => __(':first for the first entry in a category, :additional for each additional one', [
                'first' => $first,
                'additional' => $tier->price($currency, 'additional_entry')->format(),
            ]),
            PricingModel::Bundle => __(':price per entry, or :size entries in a category for :bundle', [
                'price' => $first,
                'size' => $tier->bundleSize($currency),
                'bundle' => (new Money((int) ($tier->prices[$currency]['bundle_price'] ?? 0), $currency))->format(),
            ]),
        };
    }
}
