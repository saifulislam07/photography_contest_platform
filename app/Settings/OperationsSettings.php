<?php

namespace App\Settings;

use Carbon\CarbonImmutable;
use Spatie\LaravelSettings\Settings;

/**
 * Operational kill switches (Phase 20), changed from Admin → Settings → Operations:
 * pausing payment methods during a gateway outage and a site-wide banner.
 */
class OperationsSettings extends Settings
{
    /**
     * Gateway keys (config/payments.php) not offered at checkout. Payments already
     * started keep being verified (callbacks, webhooks, reconciliation).
     *
     * @var array<int, string>
     */
    public array $paused_gateways;

    public bool $banner_enabled;

    public ?string $banner_message;

    /** info | warning | critical */
    public string $banner_level;

    public ?string $banner_link_url;

    public ?string $banner_link_label;

    /** ISO 8601 UTC; the banner hides itself after this moment. */
    public ?string $banner_ends_at;

    public const BANNER_LEVELS = ['info' => 'Information', 'warning' => 'Warning', 'critical' => 'Critical'];

    public static function group(): string
    {
        return 'operations';
    }

    public function isPaused(string $gateway): bool
    {
        return in_array($gateway, $this->paused_gateways, true);
    }

    public function bannerVisible(): bool
    {
        return $this->banner_enabled
            && filled($this->banner_message)
            && ($this->banner_ends_at === null || CarbonImmutable::parse($this->banner_ends_at)->isFuture());
    }
}
