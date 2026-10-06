<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Winners gallery and press downloads (Phase 21).
        $this->migrator->add('gallery.winners_unwatermarked', true);
        $this->migrator->add('gallery.show_finalists', true);
        $this->migrator->add('gallery.press_access_days', 30);
        $this->migrator->add('gallery.press_link_minutes', 60);
    }
};
