<?php

namespace App\Data;

final readonly class DiscountLine
{
    public function __construct(
        public string $label,
        public Money $amount,
        public ?int $couponId = null,
    ) {
        //
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'amount' => $this->amount->toArray()];
    }
}
