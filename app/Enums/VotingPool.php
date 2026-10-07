<?php

namespace App\Enums;

/**
 * Which entries a People's Choice round shows (Phase 22).
 */
enum VotingPool: string
{
    case Shortlisted = 'shortlisted';
    case Finalists = 'finalists';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Shortlisted => 'Shortlisted entries',
            self::Finalists => 'Finalists',
            self::Manual => 'Hand-picked entries',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Shortlisted => 'Every entry that reached the shortlist (finalists and winners included).',
            self::Finalists => 'Every finalist (award winners included).',
            self::Manual => 'Entries you pick one by one.',
        };
    }

    /**
     * The result stage an entry needs for this pool, or null when picked by hand.
     */
    public function minimumStage(): ?ResultStage
    {
        return match ($this) {
            self::Shortlisted => ResultStage::Shortlisted,
            self::Finalists => ResultStage::Finalist,
            self::Manual => null,
        };
    }
}
