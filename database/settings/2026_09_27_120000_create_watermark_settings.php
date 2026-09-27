<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('watermark.image', null); // path on the public disk; null = no watermark
        $this->migrator->add('watermark.position', 'bottom-right');
        $this->migrator->add('watermark.opacity', 60); // percent
        $this->migrator->add('watermark.scale', 18); // watermark width as % of the image width
    }
};
