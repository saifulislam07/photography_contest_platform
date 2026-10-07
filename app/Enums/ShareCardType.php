<?php

namespace App\Enums;

/**
 * Share cards of an entry (Phase 24). Result cards exist only once the edition's
 * results are published (App\Services\Marketing\ShareCards).
 */
enum ShareCardType: string
{
    case Entered = 'entered';
    case Shortlisted = 'shortlisted';
    case Winner = 'winner';

    public function isResult(): bool
    {
        return $this !== self::Entered;
    }

    /**
     * The card an entry's result earns, if any.
     */
    public static function forResult(ResultStage $stage, bool $hasAward): ?self
    {
        return match (true) {
            $hasAward => self::Winner,
            $stage->atLeast(ResultStage::Shortlisted) => self::Shortlisted,
            default => null,
        };
    }
}
