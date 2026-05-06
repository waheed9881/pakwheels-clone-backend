<?php

namespace Database\Seeders;

use App\Support\AppPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        AppPermissions::syncDefinitions();

        foreach (AppPermissions::roleDefaultPermissions() as $roleName => $permissionNames) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', AppPermissions::GUARD)->first();
            if ($role === null) {
                continue;
            }
            $role->syncPermissions($permissionNames);
        }
    }
}
