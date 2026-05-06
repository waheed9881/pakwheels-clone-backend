<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Minimal buyer accounts for HR/admin demos — no marketplace listings.
 */
class BuyerAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['name' => 'Ayan Rahman', 'email' => 'buyer1@banglarchaka.test', 'phone' => '+8801755000101', 'locale' => 'en'],
            ['name' => 'Sadia Noor', 'email' => 'buyer2@banglarchaka.test', 'phone' => '+8801755000102', 'locale' => 'bn'],
            ['name' => 'Tanvir Hasan', 'email' => 'buyer3@banglarchaka.test', 'phone' => '+8801755000103', 'locale' => 'en'],
            ['name' => 'Mim Akter', 'email' => 'buyer4@banglarchaka.test', 'phone' => '+8801755000104', 'locale' => 'bn'],
        ];

        foreach ($accounts as $account) {
            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'phone' => $account['phone'],
                    'password' => 'password',
                    'status' => 'active',
                    'locale' => $account['locale'],
                    'avatar_path' => null,
                ]
            );
            $user->syncRoles(['buyer']);
        }
    }
}
