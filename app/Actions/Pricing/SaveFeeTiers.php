<?php

namespace App\Actions\Pricing;

use App\Data\Money;
use App\Enums\EditionPhase;
use App\Enums\PricingModel;
use App\Models\Edition;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replaces an edition's fee tiers with the rows of the admin form. Prices arrive
 * in major units ("25.50") and are stored in minor units. A row without any
 * price is ignored (no fee for that period / category).
 */
class SaveFeeTiers
{
    /**
     * @param  array<int, array<string, mixed>>  $rows  form rows, keyed by row index
     * @param  list<string>  $currencies
     *
     * @throws ValidationException
     */
    public function handle(Edition $edition, array $rows, array $currencies): void
    {
        $tiers = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $prices = $this->prices($row, $currencies);

            if ($prices === []) {
                continue;
            }

            $phase = EditionPhase::from((string) $row['phase']);
            $model = PricingModel::from((string) $row['pricing_model']);
            $categoryId = filled($row['category_id'] ?? null) ? (int) $row['category_id'] : null;
            $key = $phase->value.'|'.($categoryId ?? 'default');

            if (isset($tiers[$key])) {
                $errors["tiers.{$index}.category_id"] = __('There is already a fee for this category in :phase.', ['phase' => __($phase->label())]);

                continue;
            }

            foreach ($currencies as $currency) {
                foreach ($model->keys() as $priceKey) {
                    if (! isset($prices[$currency][$priceKey])) {
                        $errors["tiers.{$index}.prices.{$currency}.{$priceKey}"] = __(':field is required for :model.', [
                            'field' => $currency.' '.str_replace('_', ' ', $priceKey),
                            'model' => __($model->label()),
                        ]);
                    }
                }
            }

            $tiers[$key] = ['phase' => $phase, 'category_id' => $categoryId, 'pricing_model' => $model, 'prices' => $prices];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($edition, $tiers) {
            $edition->feeTiers()->delete();

            foreach ($tiers as $tier) {
                $edition->feeTiers()->create($tier);
            }
        });

        activity('pricing')->performedOn($edition)->event('fees_updated')->log('Updated entry fees');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $currencies
     * @return array<string, array<string, int>>
     */
    private function prices(array $row, array $currencies): array
    {
        $prices = [];

        foreach ($currencies as $currency) {
            foreach ((array) ($row['prices'][$currency] ?? []) as $key => $value) {
                if (! filled($value)) {
                    continue;
                }

                $prices[$currency][$key] = $key === 'bundle_size'
                    ? (int) $value
                    : Money::fromMajor((string) $value, $currency)->amount;
            }
        }

        return $prices;
    }
}
