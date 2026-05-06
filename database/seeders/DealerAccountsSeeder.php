<?php

namespace Database\Seeders;

use App\Models\Dealer;
use App\Models\DealerBranch;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\DealerWorkspaceBootstrap;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Demo dealer login for manual QA (portal, scoped HR / finance).
 */
class DealerAccountsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Role::query()->where('name', 'dealer')->exists()) {
            $this->call(RoleSeeder::class);
        }

        $user = User::query()->updateOrCreate(
            ['email' => 'dealer@banglarchaka.test'],
            [
                'name' => 'Demo Dealer',
                'phone' => '+8801755000200',
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
                'avatar_path' => 'https://images.unsplash.com/photo-1560250097-0b93528c311a?auto=format&fit=crop&w=256&q=80',
            ]
        );

        $user->syncRoles(['dealer']);

        $dealer = Dealer::query()->updateOrCreate(
            ['owner_user_id' => $user->id],
            [
                'slug' => 'demo-showroom-dhaka',
                'business_name' => 'Premium Motors Dhaka (Demo)',
                'about' => <<<'TXT'
Welcome to our Gulshan flagship — demo showroom profile on BanglarChaka.

We stock inspected used sedans, SUVs, and family wagons with clear service history.
• In-house mechanical check & short warranty on selected units
• Trade-in assistance and bank liaison for hire-purchase
• Same-day test drives (book via WhatsApp)

This profile is seeded with demo imagery and listings for UI review.
TXT,
                'logo_path' => 'https://images.unsplash.com/photo-1583121274602-3e2820c69888?auto=format&fit=crop&w=320&q=80',
                'banner_path' => 'https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=2000&q=80',
                'whatsapp' => '+8801712345678',
                'website' => 'https://banglarchaka.test/demo-showroom',
                'verified_at' => now(),
                'response_rate_percent' => 96,
                'avg_response_time_seconds' => 420,
                'subscription_status' => 'premium',
            ]
        );

        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $premiumPlan = SubscriptionPlan::query()->where('slug', 'premium')->first();
        if ($premiumPlan) {
            Subscription::query()->updateOrCreate(
                [
                    'subscriber_type' => 'dealer',
                    'subscriber_id' => $dealer->id,
                ],
                [
                    'subscription_plan_id' => $premiumPlan->id,
                    'status' => 'active',
                    'trial_ends_at' => null,
                    'current_period_start' => now()->startOfMonth(),
                    'current_period_end' => now()->startOfMonth()->addMonth(),
                    'cancel_at_period_end' => false,
                    'canceled_at' => null,
                    'failed_payment_attempts' => 0,
                ]
            );
        }

        DealerBranch::query()->updateOrCreate(
            ['dealer_id' => $dealer->id, 'name' => 'Main showroom'],
            [
                'address_line' => 'Plot 12, Road 90, Gulshan 2',
                'city' => 'Dhaka',
                'district' => 'Dhaka',
                'postal_code' => '1212',
                'latitude' => 23.7947,
                'longitude' => 90.4134,
                'working_hours' => [
                    'Sat–Thu' => '10:00 – 20:00',
                    'Fri' => '15:00 – 21:00',
                ],
                'is_primary' => true,
            ]
        );

        DealerBranch::query()
            ->where('dealer_id', $dealer->id)
            ->where('name', '!=', 'Main showroom')
            ->update(['is_primary' => false]);
    }
}
