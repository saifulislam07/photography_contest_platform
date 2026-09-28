<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Organizer details for invoices and credit notes, and the refund policy window.
 */
class BillingSettings extends Settings
{
    public string $organizer_name;

    public string $organizer_address;

    public string $organizer_email;

    public ?string $tax_id;

    public ?string $invoice_footer;

    /** Refunds requested later than this after payment get a warning (not blocked). */
    public int $refund_window_days;

    public static function group(): string
    {
        return 'billing';
    }
}
