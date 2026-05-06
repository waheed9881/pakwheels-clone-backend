<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Demo platform admins (local/staging). Run via php artisan db:seed or migrate:fresh --seed.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! Role::query()->where('name', 'super_admin')->exists()) {
            $this->call(RoleSeeder::class);
        }

        /** Plain password aligns with DealerAccountsSeeder / BuyerAccountsSeeder / HrDemoSeeder (`password`). Change in production. */
        $primary = User::query()->updateOrCreate(
            ['email' => 'admin@banglarchaka.local'],
            [
                'name' => 'Platform Admin',
                'phone' => '+8801700000001',
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
                'avatar_path' => null,
            ]
        );
        $primary->syncRoles(['super_admin']);

        $legacy = User::query()->updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test Admin',
                'phone' => '+8801700000000',
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
                'avatar_path' => 'https://i.pravatar.cc/300?img=7',
            ]
        );
        $legacy->syncRoles(['super_admin']);
    }
}
