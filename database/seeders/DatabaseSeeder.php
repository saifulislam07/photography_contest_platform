<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Minimal data for a fresh install (`php artisan migrate:fresh --seed`): roles,
 * the CMS pages and one photographer. For a fully populated site use DemoSeeder.
 *
 * Model events stay on: models sanitize HTML and build slugs in their hooks.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, CmsPagesSeeder::class]);

        User::factory()->withRole(Role::Photographer)->create([
            'name' => 'Test Photographer',
            'email' => 'test@example.com',
        ]);
    }
}
