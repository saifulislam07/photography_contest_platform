<?php

namespace App\Data;

use App\Enums\CouponRejection;
use App\Enums\EditionPhase;
use Carbon\CarbonImmutable;

/**
 * The result of App\Services\Pricing\PriceCalculator. Phase 11 stores toArray()
 * as the order's price snapshot.
 */
final readonly class PriceBreakdown
{
    /**
     * @param  list<PriceLine>  $lines
     * @param  list<DiscountLine>  $discounts
     * @param  list<string>  $warnings
     * @param  array{code: string, id: int, summary: string}|null  $coupon  the applied coupon
     * @param  array{code: string, reason: CouponRejection, message: string}|null  $couponRejection
     * @param  array{phase: EditionPhase, at: CarbonImmutable, subtotal: Money}|null  $nextPriceChange  only when prices go up
     */
    public function __construct(
        public string $currency,
        public ?EditionPhase $phase,
        public array $lines,
        public Money $subtotal,
        public array $discounts,
        public Money $total,
        public ?array $coupon,
        public ?array $couponRejection,
        public array $warnings,
        public ?array $nextPriceChange,
        public CarbonImmutable $calculatedAt,
    ) {
        //
    }

    public function discountTotal(): Money
    {
        return array_reduce($this->discounts, fn (Money $sum, DiscountLine $line) => $sum->add($line->amount), Money::zero($this->currency));
    }

    /**
     * Whether an order can be created from this breakdown.
     */
    public function isPayable(): bool
    {
        return $this->warnings === [] && $this->lines !== [];
    }

    public function isFree(): bool
    {
        return $this->isPayable() && $this->total->isZero();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => $this->currency,
            'phase' => $this->phase?->value,
            'phaseLabel' => $this->phase ? __($this->phase->label()) : null,
            'lines' => array_map(fn (PriceLine $line) => $line->toArray(), $this->lines),
            'subtotal' => $this->subtotal->toArray(),
            'discounts' => array_map(fn (DiscountLine $line) => $line->toArray(), $this->discounts),
            'discountTotal' => $this->discountTotal()->toArray(),
            'total' => $this->total->toArray(),
            'coupon' => $this->coupon,
            'couponRejection' => $this->couponRejection === null ? null : [
                'code' => $this->couponRejection['code'],
                'reason' => $this->couponRejection['reason']->value,
                'message' => $this->couponRejection['message'],
            ],
            'warnings' => $this->warnings,
            'nextPriceChange' => $this->nextPriceChange === null ? null : [
                'phase' => $this->nextPriceChange['phase']->value,
                'phaseLabel' => __($this->nextPriceChange['phase']->label()),
                'at' => $this->nextPriceChange['at']->toIso8601ZuluString(),
                'subtotal' => $this->nextPriceChange['subtotal']->toArray(),
            ],
            'payable' => $this->isPayable(),
            'calculatedAt' => $this->calculatedAt->toIso8601ZuluString(),
        ];
    }
}
