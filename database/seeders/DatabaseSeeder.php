<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, CmsPagesSeeder::class]);

        User::factory()->withRole(Role::Photographer)->create([
            'name' => 'Test Photographer',
            'email' => 'test@example.com',
        ]);
    }
}
