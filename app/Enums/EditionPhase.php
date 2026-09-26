<?php

namespace App\Enums;

/**
 * The lifecycle of an edition, in chronological order. Declaration order matters:
 * phase windows must follow it (see ordinal()).
 */
enum EditionPhase: string
{
    case Draft = 'draft';
    case Announced = 'announced';
    case EarlyBird = 'early_bird';
    case Regular = 'regular';
    case Late = 'late';
    case Closed = 'closed';
    case Judging = 'judging';
    case Results = 'results';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Announced => 'Announced',
            self::EarlyBird => 'Early bird',
            self::Regular => 'Regular',
            self::Late => 'Late entry',
            self::Closed => 'Closed',
            self::Judging => 'Judging',
            self::Results => 'Results',
            self::Archived => 'Archived',
        };
    }

    public function acceptsSubmissions(): bool
    {
        return in_array($this, [self::EarlyBird, self::Regular, self::Late], true);
    }

    /**
     * Whether the edition is visible on the public site in this phase.
     */
    public function isPublic(): bool
    {
        return $this !== self::Draft;
    }

    /**
     * Position in the lifecycle (draft = 0).
     */
    public function ordinal(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /**
     * Phases that can be scheduled with a start date. Draft is implicit:
     * an edition is in draft until its first window starts.
     *
     * @return list<self>
     */
    public static function schedulable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $phase) => $phase !== self::Draft));
    }
}
