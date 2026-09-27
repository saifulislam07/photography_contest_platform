<?php

namespace App\Data;

use InvalidArgumentException;

/**
 * An amount in integer minor units (cents, paisa) of one currency.
 *
 * Rounding rule, used everywhere money is divided: round half up (away from zero)
 * to the nearest minor unit. Arithmetic across currencies is an error.
 */
final readonly class Money
{
    /** Minor units per major unit. Both supported currencies use 2 decimals. */
    private const EXPONENT = ['USD' => 2, 'BDT' => 2];

    private const SYMBOLS = ['USD' => '$', 'BDT' => '৳'];

    public function __construct(
        public int $amount,
        public string $currency,
    ) {
        if (! isset(self::EXPONENT[$currency])) {
            throw new InvalidArgumentException("Unsupported currency {$currency}.");
        }
    }

    public static function zero(string $currency): self
    {
        return new self(0, $currency);
    }

    /**
     * From a major-unit amount as typed in forms ("12.50" → 1250).
     */
    public static function fromMajor(string|int|float $major, string $currency): self
    {
        $factor = 10 ** (self::EXPONENT[$currency] ?? 2);

        return new self((int) round((float) $major * $factor, 0, PHP_ROUND_HALF_UP), $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    public function multiply(int $times): self
    {
        return new self($this->amount * $times, $this->currency);
    }

    /**
     * A percentage of this amount, rounded half up to the minor unit
     * (15% of 3333 = 499.95 → 500).
     */
    public function percentage(float $percent): self
    {
        return new self((int) round($this->amount * $percent / 100, 0, PHP_ROUND_HALF_UP), $this->currency);
    }

    public function min(self $other): self
    {
        $this->assertSameCurrency($other);

        return $this->amount <= $other->amount ? $this : $other;
    }

    public function max(self $other): self
    {
        $this->assertSameCurrency($other);

        return $this->amount >= $other->amount ? $this : $other;
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount === $other->amount;
    }

    public function toMajor(): float
    {
        return $this->amount / (10 ** self::EXPONENT[$this->currency]);
    }

    /**
     * "USD 25", "USD 12.50", "BDT 2,500". Whole amounts drop the decimals.
     */
    public function format(): string
    {
        $decimals = $this->amount % (10 ** self::EXPONENT[$this->currency]) === 0 ? 0 : self::EXPONENT[$this->currency];

        return $this->currency.' '.number_format($this->toMajor(), $decimals);
    }

    public function symbol(): string
    {
        return self::SYMBOLS[$this->currency];
    }

    /**
     * @return array{amount: int, currency: string, formatted: string}
     */
    public function toArray(): array
    {
        return ['amount' => $this->amount, 'currency' => $this->currency, 'formatted' => $this->format()];
    }

    /**
     * @return list<string>
     */
    public static function currencies(): array
    {
        return array_keys(self::EXPONENT);
    }

    private function assertSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException("Cannot combine {$this->currency} with {$other->currency}.");
        }
    }
}
