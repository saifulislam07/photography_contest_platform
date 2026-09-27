<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Pricing\SaveFeeTiers;
use App\Enums\PricingModel;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\FeeTier;
use App\Services\Pricing\CurrencyResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Entry fees of an edition per price period, with optional per-category fees.
 */
class FeeTierController extends Controller
{
    public function edit(Edition $edition, CurrencyResolver $currencies): View
    {
        $tiers = $edition->feeTiers()->get();
        $rows = [];

        foreach (FeeTier::PHASES as $phase) {
            $phaseTiers = $tiers->filter(fn (FeeTier $tier) => $tier->phase === $phase);
            $default = $phaseTiers->first(fn (FeeTier $tier) => $tier->category_id === null);

            // The default row always shows; overrides follow, plus one blank row to add another.
            $rows[] = $this->row($phase->value, $default, isDefault: true);
            foreach ($phaseTiers->filter(fn (FeeTier $tier) => $tier->category_id !== null) as $override) {
                $rows[] = $this->row($phase->value, $override);
            }
            $rows[] = $this->row($phase->value, null);
        }

        return view('admin::fees.edit', [
            'edition' => $edition,
            'rows' => $rows,
            'phases' => FeeTier::PHASES,
            'models' => collect(PricingModel::cases())->mapWithKeys(fn (PricingModel $model) => [$model->value => $model->label()])->all(),
            'categories' => $edition->categories()->get()->mapWithKeys(fn ($category) => [$category->id => $category->name])->all(),
            'currencies' => $currencies->available(),
        ]);
    }

    public function update(Request $request, Edition $edition, SaveFeeTiers $save, CurrencyResolver $currencies): RedirectResponse
    {
        $request->validate([
            'tiers' => ['array'],
            'tiers.*.phase' => ['required', Rule::in(array_map(fn ($phase) => $phase->value, FeeTier::PHASES))],
            'tiers.*.category_id' => ['nullable', Rule::exists('categories', 'id')->where('edition_id', $edition->id)],
            'tiers.*.pricing_model' => ['required', Rule::enum(PricingModel::class)],
            'tiers.*.prices' => ['array'],
            'tiers.*.prices.*.first_entry' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tiers.*.prices.*.additional_entry' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tiers.*.prices.*.bundle_size' => ['nullable', 'integer', 'min:2', 'max:100'],
            'tiers.*.prices.*.bundle_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $save->handle($edition, $this->withoutBlankOverrides($request), $currencies->available());

        return back()->with('status', 'Entry fees saved.');
    }

    /**
     * Blank override rows (no category chosen) are only placeholders for adding one.
     * Keys are kept so validation errors point at the right form row.
     *
     * @return array<int, array<string, mixed>>
     */
    private function withoutBlankOverrides(Request $request): array
    {
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $request->input('tiers', []);

        return array_filter($rows, fn (array $row) => ($row['default'] ?? '0') === '1' || filled($row['category_id'] ?? null));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $phase, ?FeeTier $tier, bool $isDefault = false): array
    {
        $prices = [];
        foreach ($tier->prices ?? [] as $currency => $values) {
            foreach ($values as $key => $value) {
                $prices[$currency][$key] = $key === 'bundle_size' ? $value : number_format($value / 100, 2, '.', '');
            }
        }

        return [
            'phase' => $phase,
            'default' => $isDefault,
            'category_id' => $tier?->category_id,
            'pricing_model' => $tier->pricing_model->value ?? PricingModel::PerEntry->value,
            'prices' => $prices,
        ];
    }
}
