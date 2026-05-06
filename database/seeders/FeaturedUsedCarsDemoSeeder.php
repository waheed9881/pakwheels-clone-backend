<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Marks several live used_car listings as featured so /used-cars/featured and featured filters show real rows.
 */
class FeaturedUsedCarsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $ids = Listing::query()
            ->where('listing_type', 'used_car')
            ->where('status', 'active')
            ->whereNotNull('approved_at')
            ->orderBy('id')
            ->limit(12)
            ->pluck('id');

        if ($ids->isEmpty()) {
            $user = User::query()->where('status', 'active')->orderBy('id')->first();
            $cat = Category::query()->where('slug', 'used-cars')->first();
            if ($user && $cat) {
                for ($i = 1; $i <= 5; $i++) {
                    Listing::create([
                        'user_id' => $user->id,
                        'category_id' => $cat->id,
                        'listing_type' => 'used_car',
                        'title' => "Demo featured used car #{$i}",
                        'description' => 'Seeded demo listing for featured used cars browse.',
                        'price' => 850000 + ($i * 50000),
                        'currency' => 'BDT',
                        'condition' => 'used',
                        'status' => 'active',
                        'approved_at' => now(),
                        'location_city' => 'Dhaka',
                        'vehicle_year' => (int) (2022 - $i),
                        'mileage_km' => 15000 * $i,
                        'fuel_type' => 'petrol',
                        'transmission' => 'automatic',
                        'featured' => true,
                        'featured_until' => now()->addDays(60),
                    ]);
                }
            }

            return;
        }

        foreach ($ids->take(8) as $id) {
            Listing::query()->whereKey($id)->update([
                'featured' => true,
                'featured_until' => now()->addDays(45),
            ]);
        }
    }
}
