<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Models\VehicleModel;
use App\Support\ListingMarketplaceIndexes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sample marketplace rows for the demo dealer (used_car + new_bike showroom stock). Safe to run alone after roles,
 * categories, and DealerAccountsSeeder. Brand/model attach when CSV or minimal catalog populated `brands` / `vehicle_models`.
 */
class ListingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $dealer = Dealer::query()->where('slug', 'demo-showroom-dhaka')->first();
        if ($dealer === null) {
            $this->command?->error('ListingDemoSeeder: dealer demo-showroom-dhaka missing — run DealerAccountsSeeder first.');

            return;
        }

        $category = Category::query()->where('slug', 'used-cars')->first();
        if ($category === null) {
            $this->command?->error('ListingDemoSeeder: category used-cars missing — run CategorySeeder first.');

            return;
        }

        $pairs = $this->resolveBrandModelPairs();

        if ($pairs === []) {
            $this->attemptBrandModelImport();
            $pairs = $this->resolveBrandModelPairs();
        }

        while (count($pairs) < 4 && $pairs !== []) {
            $pairs[] = $pairs[0];
        }

        $rows = [
            [
                'slug' => 'seed-marketplace-used-car-alpha',
                'title' => 'City sedan — inspected, full service (seed)',
                'description' => 'Seeded listing. Single-owner commuter. Climate control Android panel. Negotiable within reason.',
                'price' => 1950000,
                'year' => 2019,
                'mileage' => 38500,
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
                'slug' => 'seed-marketplace-used-car-beta',
                'title' => 'Family SUV — sunroof, cruise control (seed)',
                'description' => 'Seeded SUV. Alloy rims, ABS, dual-zone climate. Highway driven; rear bumper repaint noted.',
                'price' => 3490000,
                'year' => 2020,
                'mileage' => 48000,
                'fuel' => 'Petrol',
                'transmission' => 'Automatic',
                'city' => 'Chattogram',
                'featured' => false,
                'images' => [
                    'https://images.unsplash.com/photo-1519641471654-76ce0107ad1b?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
            [
                'slug' => 'seed-marketplace-used-car-gamma',
                'title' => 'Hatcback — agile city runabout (seed)',
                'description' => 'Compact hatch push start smart key. Good tyres; ideal for Dhaka lanes.',
                'price' => 1120000,
                'year' => 2016,
                'mileage' => 72000,
                'fuel' => 'Petrol',
                'transmission' => 'Manual',
                'city' => 'Gazipur',
                'featured' => false,
                'images' => [
                    'https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
            [
                'slug' => 'seed-marketplace-used-car-delta',
                'title' => 'Comfort wagon — ABS airbags navigation (seed)',
                'description' => 'Imported recondition grade story for filter demos. Spacious boot, cruise comfortable on highway.',
                'price' => 2650000,
                'year' => 2018,
                'mileage' => 55000,
                'fuel' => 'Petrol',
                'transmission' => 'Automatic',
                'city' => 'Sylhet',
                'featured' => false,
                'images' => [
                    'https://images.unsplash.com/photo-1533473359331-0135ef1b58bf?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1580273916550-e323be2ae537?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
        ];

        foreach ($rows as $i => $demo) {
            $brandId = null;
            $vehicleModelId = null;
            if ($pairs !== []) {
                $brandId = $pairs[$i]['brand']->id;
                $vehicleModelId = $pairs[$i]['model']->id;
            }

            $brandName = $brandId ? Brand::query()->whereKey($brandId)->value('name') : '';
            $modelName = $vehicleModelId
                ? (string) VehicleModel::query()->whereKey($vehicleModelId)->value('name')
                : '';

            $searchBlob = strtolower(implode(' ', array_filter([
                $demo['title'],
                $brandName,
                $modelName,
                $demo['city'],
            ])));

            $listing = Listing::query()->firstOrNew(['slug' => $demo['slug']]);
            if (! $listing->exists) {
                $listing->public_id = (string) Str::uuid();
            }

            $listing->fill([
                'user_id' => $dealer->owner_user_id,
                'dealer_id' => $dealer->id,
                'category_id' => $category->id,
                'brand_id' => $brandId,
                'vehicle_model_id' => $vehicleModelId,
                'listing_type' => 'used_car',
                'title' => $demo['title'],
                'description' => $demo['description'],
                'price' => $demo['price'],
                'currency' => 'BDT',
                'condition' => 'used',
                'status' => 'active',
                'featured' => $demo['featured'],
                'featured_until' => $demo['featured'] ? now()->addDays(45) : null,
                'urgent' => false,
                'approved_at' => now(),
                'location_city' => $demo['city'],
                'vehicle_year' => $demo['year'],
                'mileage_km' => $demo['mileage'],
                'fuel_type' => $demo['fuel'],
                'transmission' => $demo['transmission'],
                'dynamic_attributes' => [
                    'seed_source' => 'ListingDemoSeeder',
                    'seed_slug' => $demo['slug'],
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

            ListingMarketplaceIndexes::persistForListing($listing->fresh());
        }

        if ($pairs === []) {
            $this->command?->warn('ListingDemoSeeder: no brands/models in DB — listings created without make/model links. Import BanglarChakaCarsCsvSeeder or add brands/models, then run this again.');
        }

        $this->command?->info('ListingDemoSeeder: 4 seeded used_car listings (slugs seed-marketplace-used-car-*).');

        $this->seedNewBikeDealerListings($dealer);
    }

    private function seedNewBikeDealerListings(Dealer $dealer): void
    {
        $category = Category::query()->where('slug', 'new-bikes')->first();
        if ($category === null) {
            $this->command?->warn('ListingDemoSeeder: category new-bikes missing — skip new_bike seeds (run CategorySeeder).');

            return;
        }

        $pairs = $this->resolveBikeBrandModelPairs();
        if ($pairs === []) {
            $this->attemptBikeBrandModelImport();
            $pairs = $this->resolveBikeBrandModelPairs();
        }

        while (count($pairs) < 2 && $pairs !== []) {
            $pairs[] = $pairs[0];
        }

        $rows = [
            [
                'slug' => 'seed-marketplace-new-bike-alpha',
                'title' => '2026 commuter — showroom warranty (seed)',
                'description' => 'Seeded new bike from demo dealer. Official invoice, registration assist available.',
                'price' => 189000,
                'year' => (int) now()->format('Y'),
                'city' => 'Dhaka',
                'featured' => true,
                'images' => [
                    'https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=1200&q=80',
                    'https://images.unsplash.com/photo-1568772585407-9361f9bf3a87?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
            [
                'slug' => 'seed-marketplace-new-bike-beta',
                'title' => 'Sports naked — fresh stock (seed)',
                'description' => 'Seeded new bike listing for dealer inventory demos and /new-bikes dealer strip.',
                'price' => 389000,
                'year' => (int) now()->format('Y'),
                'city' => 'Dhaka',
                'featured' => false,
                'images' => [
                    'https://images.unsplash.com/photo-1622185135507-87d2ac2109c8?auto=format&fit=crop&w=1200&q=80',
                ],
            ],
        ];

        foreach ($rows as $i => $demo) {
            $brandId = null;
            $vehicleModelId = null;
            if ($pairs !== []) {
                $brandId = $pairs[$i]['brand']->id;
                $vehicleModelId = $pairs[$i]['model']->id;
            }

            $brandName = $brandId ? Brand::query()->whereKey($brandId)->value('name') : '';
            $modelName = $vehicleModelId
                ? (string) VehicleModel::query()->whereKey($vehicleModelId)->value('name')
                : '';

            $searchBlob = strtolower(implode(' ', array_filter([
                $demo['title'],
                $brandName,
                $modelName,
                $demo['city'],
                'new bike',
            ])));

            $listing = Listing::query()->firstOrNew(['slug' => $demo['slug']]);
            if (! $listing->exists) {
                $listing->public_id = (string) Str::uuid();
            }

            $listing->fill([
                'user_id' => $dealer->owner_user_id,
                'dealer_id' => $dealer->id,
                'category_id' => $category->id,
                'brand_id' => $brandId,
                'vehicle_model_id' => $vehicleModelId,
                'listing_type' => 'new_bike',
                'title' => $demo['title'],
                'description' => $demo['description'],
                'price' => $demo['price'],
                'currency' => 'BDT',
                'condition' => 'new',
                'status' => 'active',
                'featured' => $demo['featured'],
                'featured_until' => $demo['featured'] ? now()->addDays(45) : null,
                'urgent' => false,
                'approved_at' => now(),
                'location_city' => $demo['city'],
                'vehicle_year' => $demo['year'],
                'mileage_km' => null,
                'fuel_type' => 'Petrol',
                'transmission' => null,
                'dynamic_attributes' => [
                    'seed_source' => 'ListingDemoSeeder',
                    'seed_slug' => $demo['slug'],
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

            ListingMarketplaceIndexes::persistForListing($listing->fresh());
        }

        if ($pairs === []) {
            $this->command?->warn('ListingDemoSeeder: no bike brands/models — new_bike seeds missing make/model (run MinimalVehicleCatalogSeeder or BanglarChakaBikesCsvSeeder).');
        }

        $this->command?->info('ListingDemoSeeder: 2 seeded new_bike dealer listings (slugs seed-marketplace-new-bike-*).');
    }

    /**
     * @return array<int, array{brand: Brand, model: VehicleModel}>
     */
    private function resolveBrandModelPairs(): array
    {
        $pairs = [];
        foreach (Brand::query()->orderBy('id')->take(8)->get() as $brand) {
            $model = $brand->vehicleModels()->orderBy('id')->first();
            if ($model !== null) {
                $pairs[] = ['brand' => $brand, 'model' => $model];
            }
            if (count($pairs) >= 4) {
                break;
            }
        }

        return $pairs;
    }

    /**
     * @return array<int, array{brand: Brand, model: VehicleModel}>
     */
    private function resolveBikeBrandModelPairs(): array
    {
        $pairs = [];
        foreach (Brand::query()->whereIn('vehicle_class', ['bike', 'both'])->orderBy('id')->take(12)->get() as $brand) {
            $model = $brand->vehicleModels()->orderBy('id')->first();
            if ($model !== null) {
                $pairs[] = ['brand' => $brand, 'model' => $model];
            }
            if (count($pairs) >= 4) {
                break;
            }
        }

        return $pairs;
    }

    private function attemptBrandModelImport(): void
    {
        $this->command?->warn('ListingDemoSeeder: no brands/models found — attempting BanglarChakaCarsCsvSeeder first.');

        try {
            $this->call(BanglarChakaCarsCsvSeeder::class);
        } catch (Throwable $e) {
            $this->command?->warn('ListingDemoSeeder: BanglarChakaCarsCsvSeeder failed: '.$e->getMessage());
        }
    }

    private function attemptBikeBrandModelImport(): void
    {
        $this->command?->warn('ListingDemoSeeder: no bike brands/models — attempting BanglarChakaBikesCsvSeeder.');

        try {
            $this->call(BanglarChakaBikesCsvSeeder::class);
        } catch (Throwable $e) {
            $this->command?->warn('ListingDemoSeeder: BanglarChakaBikesCsvSeeder failed: '.$e->getMessage());
        }
    }
}
