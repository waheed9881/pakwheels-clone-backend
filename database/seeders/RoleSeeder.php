<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'super_admin',
            'admin',
            'finance_officer',
            'hr_manager',
            'account_manager',
            'moderator',
            'dealer',
            'employee',
            'seller',
            'buyer',
            'guest',
        ];

        foreach ($roles as $role) {
            Role::query()->firstOrCreate(
                ['name' => $role, 'guard_name' => 'web'],
            );
        }
    }
}
