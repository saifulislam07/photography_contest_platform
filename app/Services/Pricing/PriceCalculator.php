<?php

namespace App\Services\Pricing;

use App\Data\CartSummary;
use App\Data\DiscountLine;
use App\Data\Money;
use App\Data\PriceBreakdown;
use App\Data\PriceLine;
use App\Enums\CouponAudience;
use App\Enums\CouponRejection;
use App\Enums\CouponType;
use App\Enums\EditionPhase;
use App\Enums\PricingModel;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\FeeTier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Entry fees for a cart at a given moment. Deterministic and side-effect free:
 * it only reads (tiers, coupon, usage) and never writes. The same inputs at the
 * same moment always give the same breakdown.
 *
 * - The price period is the edition's effective phase at $at (forced phase wins,
 *   otherwise the last phase window starting at or before $at).
 * - Each category uses its own tier for that period, else the default tier.
 * - One coupon at most; rejections come back with a user-facing reason and the
 *   price without the coupon.
 */
class PriceCalculator
{
    public function __construct(
        private readonly CurrencyResolver $currencies,
        private readonly CouponUsage $usage,
        private readonly EntrantHistory $history,
    ) {
        //
    }

    public function calculate(
        Edition $edition,
        CartSummary $summary,
        User $user,
        CarbonInterface $at,
        ?string $couponCode = null,
        ?string $currency = null,
    ): PriceBreakdown {
        $at = CarbonImmutable::instance($at)->utc();
        $currency ??= $this->currencies->byCountry($user, $edition);
        $edition->loadMissing('phaseWindows');
        $phase = $edition->effectivePhaseAt($at);

        if (! in_array($phase, FeeTier::PHASES, true)) {
            return $this->empty($currency, $phase, $at, [__('Entries are not being accepted right now.')]);
        }

        [$lines, $warnings] = $this->lines($edition, $summary, $phase, $currency);
        $subtotal = $this->sum($lines, $currency);

        $discounts = [];
        $applied = null;
        $rejection = null;

        if (filled($couponCode) && $lines !== []) {
            $result = $this->applyCoupon($edition, $summary, $user, $at, $phase, $lines, $currency, (string) $couponCode);

            if ($result instanceof DiscountLine) {
                $discounts[] = $result;
                $coupon = Coupon::query()->findOrFail($result->couponId);
                $applied = ['code' => $coupon->code, 'id' => $coupon->id, 'summary' => $coupon->summary()];
            } else {
                $rejection = ['code' => Coupon::normalize((string) $couponCode), 'reason' => $result[0], 'message' => $result[0]->message($result[1])];
            }
        }

        $discountTotal = array_reduce($discounts, fn (Money $sum, DiscountLine $line) => $sum->add($line->amount), Money::zero($currency));
        $total = $subtotal->subtract($discountTotal)->max(Money::zero($currency));

        return new PriceBreakdown(
            currency: $currency,
            phase: $phase,
            lines: $lines,
            subtotal: $subtotal,
            discounts: $discounts,
            total: $total,
            coupon: $applied,
            couponRejection: $rejection,
            warnings: $warnings,
            nextPriceChange: $warnings === [] ? $this->nextPriceChange($edition, $summary, $at, $currency, $subtotal) : null,
            calculatedAt: $at,
        );
    }

    /**
     * @return array{0: list<PriceLine>, 1: list<string>}
     */
    private function lines(Edition $edition, CartSummary $summary, EditionPhase $phase, string $currency): array
    {
        /** @var Collection<int, FeeTier> $tiers */
        $tiers = FeeTier::query()->where('edition_id', $edition->id)->where('phase', $phase)->get();
        $default = $tiers->first(fn (FeeTier $tier) => $tier->category_id === null);

        $lines = [];
        $warnings = [];

        foreach ($summary->categories as $row) {
            $tier = $tiers->first(fn (FeeTier $tier) => $tier->category_id === $row['categoryId']) ?? $default;

            if ($tier === null || ! $tier->supportsCurrency($currency)) {
                $warnings[] = __('No entry fee is set for :category in :currency yet.', ['category' => $row['category'], 'currency' => $currency]);

                continue;
            }

            $lines[] = $this->line($tier, $row['categoryId'], $row['category'], $row['count'], $currency);
        }

        return [$lines, $warnings];
    }

    /**
     * Price the entries of one category with a tier.
     */
    public function line(FeeTier $tier, int $categoryId, string $category, int $count, string $currency): PriceLine
    {
        $first = $tier->price($currency, 'first_entry');
        $units = [];

        switch ($tier->pricing_model) {
            case PricingModel::PerEntry:
                $units = array_fill(0, $count, $first->amount);
                $description = __(':count × :price', ['count' => $count, 'price' => $first->format()]);
                break;

            case PricingModel::PerCategoryFirstPlusAdditional:
                $additional = $tier->price($currency, 'additional_entry');
                $units = $count > 0 ? [$first->amount, ...array_fill(0, $count - 1, $additional->amount)] : [];
                $description = $count > 1
                    ? __('First entry :first, :more × :additional', ['first' => $first->format(), 'more' => $count - 1, 'additional' => $additional->format()])
                    : __('First entry :first', ['first' => $first->format()]);
                break;

            case PricingModel::Bundle:
                $size = $tier->bundleSize($currency);
                $bundlePrice = $tier->price($currency, 'bundle_price');
                $bundles = intdiv($count, $size);
                $rest = $count % $size;

                // Spread each bundle price over its entries (the remainder goes on the first)
                // so free-entry coupons can waive single entries of a bundle.
                $base = intdiv($bundlePrice->amount, $size);
                for ($i = 0; $i < $bundles; $i++) {
                    $units[] = $base + ($bundlePrice->amount - $base * $size);
                    array_push($units, ...array_fill(0, $size - 1, $base));
                }
                if ($rest > 0) {
                    array_push($units, ...array_fill(0, $rest, $first->amount));
                }

                $parts = [];
                if ($bundles > 0) {
                    $parts[] = __(':bundles × :size for :price', ['bundles' => $bundles, 'size' => $size, 'price' => $bundlePrice->format()]);
                }
                if ($rest > 0) {
                    $parts[] = __(':count × :price', ['count' => $rest, 'price' => $first->format()]);
                }
                $description = implode(' + ', $parts);
                break;
        }

        return new PriceLine(
            categoryId: $categoryId,
            category: $category,
            count: $count,
            model: $tier->pricing_model,
            amount: new Money(array_sum($units), $currency),
            unitPrices: $units,
            description: $description,
            tierId: $tier->id,
        );
    }

    /**
     * @param  list<PriceLine>  $lines
     * @return DiscountLine|array{0: CouponRejection, 1: array<string, string|int>}
     */
    private function applyCoupon(
        Edition $edition,
        CartSummary $summary,
        User $user,
        CarbonImmutable $at,
        EditionPhase $phase,
        array $lines,
        string $currency,
        string $code,
    ): DiscountLine|array {
        $coupon = Coupon::query()->code($code)->where('edition_id', $edition->id)->first();

        // The checks run in this order; the first failing one is reported.
        // A personal coupon (referrals, Phase 24) does not exist for anyone else.
        if ($coupon === null || ($coupon->user_id !== null && $coupon->user_id !== $user->id)) {
            return [CouponRejection::NotFound, []];
        }
        if (! $coupon->is_active) {
            return [CouponRejection::Inactive, []];
        }
        if ($coupon->starts_at !== null && $at->lessThan($coupon->starts_at)) {
            return [CouponRejection::NotStarted, ['date' => $edition->toLocal($coupon->starts_at)->isoFormat('LLL')]];
        }
        if ($coupon->ends_at !== null && $at->greaterThanOrEqualTo($coupon->ends_at)) {
            return [CouponRejection::Expired, ['date' => $edition->toLocal($coupon->ends_at)->isoFormat('LLL')]];
        }
        if ($coupon->max_uses !== null && $this->usage->used($coupon, $at, $summary->cartId) >= $coupon->max_uses) {
            return [CouponRejection::UsedUp, []];
        }
        if ($coupon->max_uses_per_user !== null && $this->usage->usedBy($coupon, $user, $at, $summary->cartId) >= $coupon->max_uses_per_user) {
            return [CouponRejection::UsedByUser, []];
        }
        if (! empty($coupon->country_codes) && ! in_array((string) $user->country, $coupon->country_codes, true)) {
            return [CouponRejection::Country, []];
        }
        if ($coupon->audience !== CouponAudience::Anyone) {
            $returning = $this->history->paidInAnotherEdition($user, $edition->id);

            if ($coupon->audience === CouponAudience::FirstTime && $returning) {
                return [CouponRejection::FirstTimeOnly, []];
            }
            if ($coupon->audience === CouponAudience::Returning && ! $returning) {
                return [CouponRejection::ReturningOnly, []];
            }
        }
        if (! $coupon->combinable_with_early_bird && $phase === EditionPhase::EarlyBird) {
            return [CouponRejection::EarlyBird, []];
        }
        if ($coupon->min_entries > 0 && $summary->totalEntries() < $coupon->min_entries) {
            return [CouponRejection::MinEntries, ['count' => $coupon->min_entries]];
        }

        $eligible = empty($coupon->category_ids)
            ? $lines
            : array_values(array_filter($lines, fn (PriceLine $line) => in_array($line->categoryId, $coupon->category_ids, true)));

        if ($eligible === []) {
            $names = Category::query()->whereKey($coupon->category_ids ?? [])->get()->map(fn (Category $category) => $category->name)->implode(', ');

            return [CouponRejection::Categories, ['categories' => $names]];
        }
        if ($coupon->type === CouponType::Fixed && $coupon->currency !== $currency) {
            return [CouponRejection::Currency, ['currency' => (string) $coupon->currency]];
        }

        $eligibleSubtotal = $this->sum($eligible, $currency);

        if (! $eligibleSubtotal->isPositive()) {
            return [CouponRejection::NothingToDiscount, []];
        }

        $discount = match ($coupon->type) {
            CouponType::Percent => $eligibleSubtotal->percentage(min(100, $coupon->value)),
            CouponType::Fixed => (new Money($coupon->value, $currency))->min($eligibleSubtotal),
            CouponType::FreeEntries => $this->freeEntries($eligible, $coupon->value, $currency),
        };

        return new DiscountLine(
            label: __('Code :code (:summary)', ['code' => $coupon->code, 'summary' => $coupon->summary()]),
            amount: $discount->min($eligibleSubtotal),
            couponId: $coupon->id,
        );
    }

    /**
     * Waive the N most expensive eligible entries (the entrant's best deal).
     *
     * @param  list<PriceLine>  $eligible
     */
    private function freeEntries(array $eligible, int $count, string $currency): Money
    {
        $units = array_merge(...array_map(fn (PriceLine $line) => $line->unitPrices, $eligible));
        rsort($units);

        return new Money(array_sum(array_slice($units, 0, max(0, $count))), $currency);
    }

    /**
     * "Prices rise in X days": only when the next phase is a paid period and this
     * cart would cost more then.
     *
     * @return array{phase: EditionPhase, at: CarbonImmutable, subtotal: Money}|null
     */
    private function nextPriceChange(Edition $edition, CartSummary $summary, CarbonImmutable $at, string $currency, Money $subtotal): ?array
    {
        $next = $edition->nextPhaseWindowAfter($at);

        if ($next === null || ! in_array($next->phase, FeeTier::PHASES, true) || $summary->isEmpty()) {
            return null;
        }

        [$lines, $warnings] = $this->lines($edition, $summary, $next->phase, $currency);
        $nextSubtotal = $this->sum($lines, $currency);

        if ($warnings !== [] || $nextSubtotal->amount <= $subtotal->amount) {
            return null;
        }

        return ['phase' => $next->phase, 'at' => CarbonImmutable::instance($next->starts_at)->utc(), 'subtotal' => $nextSubtotal];
    }

    /**
     * @param  list<PriceLine>  $lines
     */
    private function sum(array $lines, string $currency): Money
    {
        return array_reduce($lines, fn (Money $sum, PriceLine $line) => $sum->add($line->amount), Money::zero($currency));
    }

    /**
     * @param  list<string>  $warnings
     */
    private function empty(string $currency, EditionPhase $phase, CarbonImmutable $at, array $warnings): PriceBreakdown
    {
        return new PriceBreakdown($currency, $phase, [], Money::zero($currency), [], Money::zero($currency), null, null, $warnings, null, $at);
    }
}
