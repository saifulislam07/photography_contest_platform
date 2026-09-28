<?php

namespace App\Enums;

/**
 * draft → open → closed → finalized. A closed round can be reopened;
 * finalized is final (results of the round are fixed, Phase 17).
 */
enum RoundStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';
    case Finalized = 'finalized';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Open => 'green',
            self::Closed => 'amber',
            self::Finalized => 'blue',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::Open],
            self::Open => [self::Closed],
            self::Closed => [self::Open, self::Finalized],
            self::Finalized => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedNext(), true);
    }
}
