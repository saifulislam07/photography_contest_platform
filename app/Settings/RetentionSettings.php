<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Data retention (docs/privacy-data-map.md). Null = keep forever.
 */
class RetentionSettings extends Settings
{
    /** Delete original files of non-selected entries this many months after results. */
    public ?int $purge_originals_after_months;

    /** Delete activity and email logs older than this many days. */
    public ?int $purge_logs_after_days;

    public static function group(): string
    {
        return 'retention';
    }
}
