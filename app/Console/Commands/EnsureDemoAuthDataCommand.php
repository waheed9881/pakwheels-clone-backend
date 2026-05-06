<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\BuyerAccountsSeeder;
use Database\Seeders\DealerAccountsSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Console\Command;

class EnsureDemoAuthDataCommand extends Command
{
    protected $signature = 'app:ensure-demo-auth';

    protected $description = 'Seed minimal roles, plans, and demo auth accounts when they are missing (safe to re-run).';

    public function handle(): int
    {
        $this->call('db:seed', ['--force' => true, '--class' => RoleSeeder::class]);
        $this->call('db:seed', ['--force' => true, '--class' => PermissionCatalogSeeder::class]);
        $this->call('db:seed', ['--force' => true, '--class' => SubscriptionPlanSeeder::class]);

        $adminExists = User::query()->whereIn('email', [
            'admin@banglarchaka.local',
            'test@example.com',
        ])->exists();
        if (! $adminExists) {
            $this->warn('No demo admin users found — seeding AdminUserSeeder.');
            $this->call('db:seed', ['--force' => true, '--class' => AdminUserSeeder::class]);
        }

        $buyerExists = User::query()->where('email', 'buyer1@banglarchaka.test')->exists();
        if (! $buyerExists) {
            $this->warn('No demo buyer users found — seeding BuyerAccountsSeeder.');
            $this->call('db:seed', ['--force' => true, '--class' => BuyerAccountsSeeder::class]);
        }

        $dealerExists = User::query()->where('email', 'dealer@banglarchaka.test')->exists();
        if (! $dealerExists) {
            $this->warn('No demo dealer user found — seeding DealerAccountsSeeder.');
            $this->call('db:seed', ['--force' => true, '--class' => DealerAccountsSeeder::class]);
        }

        $this->info('Demo auth data check complete.');

        return self::SUCCESS;
    }
}
