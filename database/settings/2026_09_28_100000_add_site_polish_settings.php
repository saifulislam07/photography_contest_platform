<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Branding: full-bleed home page hero photo.
        $this->migrator->add('branding.hero_image', null);

        // SEO: search console ownership tokens.
        $this->migrator->add('seo.google_site_verification', null);
        $this->migrator->add('seo.bing_site_verification', null);

        // Analytics (Google Analytics 4).
        $this->migrator->add('analytics.ga_measurement_id', null);
        $this->migrator->add('analytics.require_consent', true);

        // Mail: when use_custom is false the MAIL_* values from .env are used.
        $this->migrator->add('mail.use_custom', false);
        $this->migrator->add('mail.host', null);
        $this->migrator->add('mail.port', 587);
        $this->migrator->add('mail.scheme', null);
        $this->migrator->add('mail.username', null);
        $this->migrator->addEncrypted('mail.password', null);
        $this->migrator->add('mail.from_address', null);
        $this->migrator->add('mail.from_name', null);
    }
};
