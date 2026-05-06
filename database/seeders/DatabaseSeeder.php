<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RoleSeeder::class);
        $this->call(PermissionCatalogSeeder::class);
        $this->call(AdminUserSeeder::class);
        $this->call(SubscriptionPlanSeeder::class);
        $this->call(FeaturedBoostPackageSeeder::class);
        $this->call(BannerSlotSeeder::class);
        $this->call(CategorySeeder::class);
        $this->call(MinimalVehicleCatalogSeeder::class);
        $this->call(BuyerAccountsSeeder::class);
        $this->call(DealerAccountsSeeder::class);
        $this->call(BanglarChakaCarsCsvSeeder::class);
        $this->call(BanglarChakaBikesCsvSeeder::class);
        if (filter_var(env('SEED_INTERNET_USED_BIKES_BULK', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(UsedBikesInternetBulkSeeder::class);
        }
        $this->call(DealerProfileDemoSeeder::class);
        $this->call(ListingDemoSeeder::class);
        $this->call(BrandLogoSeeder::class);
        $this->call(BrandNewsSeeder::class);
        $this->call(AuctionDemoSeeder::class);
        $this->call(HrDemoSeeder::class);

        $this->call(FinanceDemoSeeder::class);

        $this->call(FeaturedUsedCarsDemoSeeder::class);
    }
}
