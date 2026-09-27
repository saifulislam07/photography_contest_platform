<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Google Analytics 4. The tag only loads for visitors who accepted analytics
 * cookies, unless require_consent is switched off (the cookie banner is Phase 14).
 */
class AnalyticsSettings extends Settings
{
    /** GA4 measurement id, e.g. G-XXXXXXXXXX. */
    public ?string $ga_measurement_id;

    public bool $require_consent;

    public static function group(): string
    {
        return 'analytics';
    }

    public function enabled(): bool
    {
        return filled($this->ga_measurement_id);
    }
}
