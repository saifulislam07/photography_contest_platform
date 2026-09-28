<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Both off by default (null); Settings → Privacy.
        $this->migrator->add('retention.purge_originals_after_months', null);
        $this->migrator->add('retention.purge_logs_after_days', null);
    }
};
