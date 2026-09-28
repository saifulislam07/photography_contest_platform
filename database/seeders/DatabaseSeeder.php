<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Minimal data for a fresh install (`php artisan migrate:fresh --seed`): roles,
 * the CMS pages, the email templates and the local login accounts from credentials.txt (not in
 * production). For a fully populated site use DemoSeeder.
 *
 * Model events stay on: models sanitize HTML and build slugs in their hooks.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, CmsPagesSeeder::class, EmailTemplateSeeder::class]);

        if (! app()->isProduction()) {
            $this->call(LocalAccountsSeeder::class);
        }
    }
}
