<?php

namespace App\Enums;

/**
 * How far an entry got. Ordered: a later case is a better result.
 */
enum ResultStage: string
{
    case NotSelected = 'not_selected';
    case Longlisted = 'longlisted';
    case Shortlisted = 'shortlisted';
    case Finalist = 'finalist';
    case HonorableMention = 'honorable_mention';
    case Winner = 'winner';

    public function label(): string
    {
        return match ($this) {
            self::NotSelected => 'Not selected',
            self::Longlisted => 'Longlisted',
            self::Shortlisted => 'Shortlisted',
            self::Finalist => 'Finalist',
            self::HonorableMention => 'Honorable mention',
            self::Winner => 'Winner',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::NotSelected => 'gray',
            self::Longlisted => 'blue',
            self::Shortlisted => 'violet',
            self::Finalist => 'amber',
            self::HonorableMention => 'green',
            self::Winner => 'red',
        };
    }

    public function ordinal(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    public function atLeast(self $other): bool
    {
        return $this->ordinal() >= $other->ordinal();
    }

    public static function max(self $a, self $b): self
    {
        return $a->ordinal() >= $b->ordinal() ? $a : $b;
    }

    /**
     * The stage an entry reaches by being in a round of this judging stage.
     */
    public static function forRound(RoundStage $stage): self
    {
        return match ($stage) {
            RoundStage::Screening => self::NotSelected,
            RoundStage::Longlist => self::Longlisted,
            RoundStage::Shortlist => self::Shortlisted,
            RoundStage::Final => self::Finalist,
        };
    }

    /**
     * The stage an entry reaches by advancing out of a round of this judging stage.
     */
    public static function afterRound(RoundStage $stage): self
    {
        return match ($stage) {
            RoundStage::Screening => self::Longlisted,
            RoundStage::Longlist => self::Shortlisted,
            RoundStage::Shortlist, RoundStage::Final => self::Finalist,
        };
    }

    /**
     * The certificate this stage earns (participation only when the edition issues them).
     */
    public function certificate(bool $participation): ?CertificateType
    {
        return match ($this) {
            self::Winner => CertificateType::Winner,
            self::HonorableMention => CertificateType::HonorableMention,
            self::Finalist => CertificateType::Finalist,
            self::Shortlisted => CertificateType::Shortlist,
            self::Longlisted, self::NotSelected => $participation ? CertificateType::Participation : null,
        };
    }
}
