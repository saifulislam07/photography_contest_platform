<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Printed on invoices and credit notes.
        $this->migrator->add('billing.organizer_name', 'International Photography Awards');
        $this->migrator->add('billing.organizer_address', 'Dhaka, Bangladesh');
        $this->migrator->add('billing.organizer_email', 'billing@example.com');
        $this->migrator->add('billing.tax_id', null);
        $this->migrator->add('billing.invoice_footer', 'Thank you for entering. Entry fees are non-transferable.');
        // Shown to finance as a warning when refunding after this many days (not enforced).
        $this->migrator->add('billing.refund_window_days', 14);
    }
};
