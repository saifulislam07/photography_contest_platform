<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Kill switches (Phase 20); all off by default.
        $this->migrator->add('operations.paused_gateways', []);
        $this->migrator->add('operations.banner_enabled', false);
        $this->migrator->add('operations.banner_message', null);
        $this->migrator->add('operations.banner_level', 'info');
        $this->migrator->add('operations.banner_link_url', null);
        $this->migrator->add('operations.banner_link_label', null);
        $this->migrator->add('operations.banner_ends_at', null);
    }
};
