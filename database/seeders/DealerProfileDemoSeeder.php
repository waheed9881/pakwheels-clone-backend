<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Models\VehicleModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Rich public dealer profile: demo listings with Unsplash images (runs after CSV imports brands/models).
 */
class DealerProfileDemoSeeder extends Seeder
{
    public function run(): void
    {
        $dealer = Dealer::query()->where('slug', 'demo-showroom-dhaka')->first();
        if ($dealer === null) {
            $this->command?->warn('DealerProfileDemoSeeder: demo-showroom-dhaka missing — run DealerAccountsSeeder first.');

            return;
        }

        $category = Category::query()->where('slug', 'used-cars')->first();
        if ($category === null) {
            $this->command?->warn('DealerProfileDemoSeeder: category used-cars missing — run CategorySeeder.');

            return;
        }

        $pairs = [];
        foreach (Brand::query()->orderBy('id')->take(5)->get() as $brand) {
            $model = VehicleModel::query()->where('brand_id', $brand->id)->orderBy('id')->first();
            if ($model !== null) {
                $pairs[] = ['brand' => $brand, 'model' => $model];
            }
            if (count($pairs) >= 3) {
                break;
            }
        }

        if ($pairs === []) {
            $this->command?->warn('DealerProfileDemoSeeder: no brands/models — run BanglarChakaCarsCsvSeeder first.');

            return;
        }

        while (count($pairs) < 3) {
            $pairs[] = $pairs[0];
        }

        $demos = [
            [
                'slug' => 'demo-dhaka-showroom-unit-alpha',
                'title' => 'Executive sedan — showroom inspected (demo)',
                'description' => 'Demo listing for dealer profile UI. Claimed single-owner, highway-driven. Fresh synthetic oil, brake pads at 70%.',
                'price' => 2280000,
                'year' => 2018,
                'mileage' => 41000,
                'fuel' => 'Petrol',
                'transmission' => 'Automatic',
                'city' => 'Dhaka',
                'featured' => true,
                'images' => [
                    'https://images.unsplash.com/photo-1549317661-bd32c8ce0db2?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1494976388531-d0858494cdd9?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
            [
                'slug' => 'demo-dhaka-showroom-unit-beta',
                'title' => 'Family SUV — panoramic roof (demo)',
                'description' => 'Demo SUV with dual-zone climate (storyline only). Seven-seat layout; bumper repaint on RR corner disclosed.',
                'price' => 3850000,
                'year' => 2019,
                'mileage' => 52000,
                'fuel' => 'Petrol',
                'transmission' => 'Automatic',
                'city' => 'Dhaka',
                'featured' => false,
                'images' => [
                    'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1533473359331-0135ef1b58bf?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
            [
                'slug' => 'demo-dhaka-showroom-unit-gamma',
                'title' => 'Sport coupe — weekend driver (demo)',
                'description' => 'Demo sports listing. Paddle-shift, sport exhaust (street legal). Tyres upgraded to UHP segment.',
                'price' => 4550000,
                'year' => 2017,
                'mileage' => 36000,
                'fuel' => 'Petrol',
                'transmission' => 'Automatic',
                'city' => 'Dhaka',
                'featured' => false,
                'images' => [
                    'https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
        ];

        foreach ($demos as $i => $demo) {
            /** @var Brand $brand */
            $brand = $pairs[$i]['brand'];
            /** @var VehicleModel $vehicleModel */
            $vehicleModel = $pairs[$i]['model'];

            $listing = Listing::query()->firstOrNew(['slug' => $demo['slug']]);
            if (! $listing->exists) {
                $listing->public_id = (string) Str::uuid();
            }

            $searchBlob = strtolower(implode(' ', array_filter([
                $demo['title'],
                $brand->name,
                $vehicleModel->name,
                $demo['city'],
            ])));

            $listing->fill([
                'user_id' => $dealer->owner_user_id,
                'dealer_id' => $dealer->id,
                'category_id' => $category->id,
                'brand_id' => $brand->id,
                'vehicle_model_id' => $vehicleModel->id,
                'listing_type' => 'used_car',
                'title' => $demo['title'],
                'description' => $demo['description'],
                'price' => $demo['price'],
                'currency' => 'BDT',
                'condition' => 'used',
                'status' => 'active',
                'featured' => $demo['featured'],
                'urgent' => false,
                'approved_at' => now(),
                'location_city' => $demo['city'],
                'vehicle_year' => $demo['year'],
                'mileage_km' => $demo['mileage'],
                'fuel_type' => $demo['fuel'],
                'transmission' => $demo['transmission'],
                'dynamic_attributes' => [
                    'demo_showcase' => true,
                    'demo_slot' => $demo['slug'],
                ],
                'search_blob' => $searchBlob,
            ]);
            $listing->save();

            ListingMedia::query()->where('listing_id', $listing->id)->delete();

            foreach ($demo['images'] as $sort => $url) {
                ListingMedia::query()->create([
                    'listing_id' => $listing->id,
                    'disk' => 'public',
                    'path' => $url,
                    'type' => 'image',
                    'sort_order' => $sort,
                ]);
            }
        }

        $this->command?->info('DealerProfileDemoSeeder: 3 demo listings with images linked to demo-showroom-dhaka.');
    }
}
