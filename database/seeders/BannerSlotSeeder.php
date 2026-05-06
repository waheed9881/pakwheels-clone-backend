<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BannerSlotSeeder extends Seeder
{
    public function run(): void
    {
        $slots = [
            ['slug' => 'homepage_hero', 'name' => 'Homepage hero', 'placement' => 'homepage'],
            ['slug' => 'category_top', 'name' => 'Category top', 'placement' => 'category'],
            ['slug' => 'listing_sidebar', 'name' => 'Listing sidebar', 'placement' => 'listing'],
        ];

        foreach ($slots as $slot) {
            DB::table('banner_slots')->updateOrInsert(
                ['slug' => $slot['slug']],
                [
                    'name' => $slot['name'],
                    'placement' => $slot['placement'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
}
