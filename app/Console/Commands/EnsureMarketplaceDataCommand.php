<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Listing;
use Database\Seeders\BanglarChakaBikesCsvSeeder;
use Database\Seeders\BanglarChakaCarsCsvSeeder;
use Database\Seeders\BannerSlotSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Database\Seeders\UsedBikesInternetBulkSeeder;
use Illuminate\Console\Command;
use Throwable;

class EnsureMarketplaceDataCommand extends Command
{
    protected $signature = 'marketplace:ensure';

    protected $description = 'Run migrations, then seed catalog and BanglarChaka used cars/bikes when listings are missing (safe for repeat runs).';

    public function handle(): int
    {
        $this->call('migrate', ['--force' => true]);

        $roots = Category::query()->whereNull('parent_id')->where('is_active', true)->count();
        if ($roots === 0) {
            $this->warn('No catalog roots — seeding roles, plans, banners, and categories.');
            $this->call('db:seed', ['--force' => true, '--class' => RoleSeeder::class]);
            $this->call('db:seed', ['--force' => true, '--class' => SubscriptionPlanSeeder::class]);
            $this->call('db:seed', ['--force' => true, '--class' => BannerSlotSeeder::class]);
            $this->call('db:seed', ['--force' => true, '--class' => CategorySeeder::class]);
        }

        $usedCars = Listing::query()->where('listing_type', 'used_car')->count();
        if ($usedCars === 0) {
            $this->warn('No used_car listings — importing BanglarChaka vehicles CSV (motorcycles in the same file import as used bikes).');
            try {
                $this->call('db:seed', ['--force' => true, '--class' => BanglarChakaCarsCsvSeeder::class]);
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return static::FAILURE;
            }
        }

        $usedBikes = Listing::query()->where('listing_type', 'used_bike')->count();
        if ($usedBikes === 0) {
            $this->warn('No used_bike listings — importing optional bikes CSV if present (see .env.example).');
            try {
                $this->call('db:seed', ['--force' => true, '--class' => BanglarChakaBikesCsvSeeder::class]);
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return static::FAILURE;
            }
        }

        $usedBikes = Listing::query()->where('listing_type', 'used_bike')->count();
        if ($usedBikes === 0 && filter_var(env('AUTO_INTERNET_USED_BIKES_BULK', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->warn('Still no used bikes — AUTO_INTERNET_USED_BIKES_BULK seeds UsedBikesInternetBulkSeeder (see .env.example).');
            try {
                $this->call('db:seed', ['--force' => true, '--class' => UsedBikesInternetBulkSeeder::class]);
            } catch (Throwable $e) {
                $this->error($e->getMessage());

                return static::FAILURE;
            }
        }

        $roots = Category::query()->whereNull('parent_id')->where('is_active', true)->count();
        $usedCars = Listing::query()->where('listing_type', 'used_car')->count();
        $usedBikes = Listing::query()->where('listing_type', 'used_bike')->count();
        $this->info("Marketplace data: {$roots} root categories, {$usedCars} used_car listings, {$usedBikes} used_bike listings.");

        return static::SUCCESS;
    }
}
