<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    /**
     * Create the first super admin. The password comes from SUPERADMIN_PASSWORD.
     */
    public function run(): void
    {
        $superAdmin = User::query()->firstOrCreate(
            ['email' => 'superadmin@gmail.com'],
            [
                'name' => 'Super Admin',
                'password' => env('SUPERADMIN_PASSWORD', 'password'),
                'email_verified_at' => now(),
            ],
        );

        $superAdmin->syncRoles([Role::SuperAdmin]);
    }
}
