<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FeaturedBoostPackageSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['slug' => 'featured_7d', 'name' => 'Featured — 7 days', 'duration_days' => 7, 'price' => 499, 'sort_order' => 10],
            ['slug' => 'featured_14d', 'name' => 'Featured — 14 days', 'duration_days' => 14, 'price' => 899, 'sort_order' => 20],
            ['slug' => 'featured_30d', 'name' => 'Featured — 30 days', 'duration_days' => 30, 'price' => 1499, 'sort_order' => 30],
        ];

        foreach ($rows as $row) {
            DB::table('featured_boost_packages')->updateOrInsert(
                ['slug' => $row['slug']],
                [
                    'name' => $row['name'],
                    'duration_days' => $row['duration_days'],
                    'price' => $row['price'],
                    'currency' => 'BDT',
                    'sort_order' => $row['sort_order'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
}
