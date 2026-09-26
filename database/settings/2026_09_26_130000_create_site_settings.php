<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // General
        $this->migrator->add('general.site_name', 'International Photography Awards');
        $this->migrator->add('general.tagline', 'An international photography contest');
        $this->migrator->add('general.support_email', 'support@example.com');
        $this->migrator->add('general.press_email', null);
        $this->migrator->add('general.social_links', []);

        // SEO
        $this->migrator->add('seo.title_suffix', ' — International Photography Awards');
        $this->migrator->add('seo.default_description', 'Enter the international photography contest: categories, prizes, jury and deadlines.');
        $this->migrator->add('seo.default_og_image', null);

        // Branding (docs/design.md)
        $this->migrator->add('branding.logo', null);
        $this->migrator->add('branding.favicon', null);
        $this->migrator->add('branding.primary_color', '#C8102E');
        $this->migrator->add('branding.primary_dark_color', '#9E0C24');
        $this->migrator->add('branding.ink_color', '#111418');
    }
};
