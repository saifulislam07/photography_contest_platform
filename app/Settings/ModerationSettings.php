<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Reason templates offered in the entry moderation forms. Staff can still edit
 * the text before sending; the reason is emailed to the entrant.
 */
class ModerationSettings extends Settings
{
    /** @var list<string> */
    public array $reject_reasons;

    /** @var list<string> */
    public array $disqualify_reasons;

    public static function group(): string
    {
        return 'moderation';
    }
}
