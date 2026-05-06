<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['slug' => 'starter', 'name' => 'Starter', 'billing_interval' => 'monthly', 'price' => 0, 'trial_days' => 3, 'listing_quota' => 10, 'featured_slots' => 0],
            ['slug' => 'silver', 'name' => 'Silver', 'billing_interval' => 'monthly', 'price' => 1999, 'trial_days' => 3, 'listing_quota' => 50, 'featured_slots' => 2],
            ['slug' => 'gold', 'name' => 'Gold', 'billing_interval' => 'monthly', 'price' => 4999, 'trial_days' => 3, 'listing_quota' => 200, 'featured_slots' => 5],
            ['slug' => 'premium', 'name' => 'Premium', 'billing_interval' => 'monthly', 'price' => 6999, 'trial_days' => 3, 'listing_quota' => 350, 'featured_slots' => 10],
            ['slug' => 'platinum', 'name' => 'Platinum', 'billing_interval' => 'monthly', 'price' => 9999, 'trial_days' => 3, 'listing_quota' => null, 'featured_slots' => null],
        ];

        foreach ($plans as $plan) {
            $featuredSlots = $plan['featured_slots'];
            unset($plan['featured_slots']);
            DB::table('subscription_plans')->updateOrInsert(
                ['slug' => $plan['slug']],
                [
                    'name' => $plan['name'],
                    'billing_interval' => $plan['billing_interval'],
                    'price' => $plan['price'],
                    'currency' => 'BDT',
                    'trial_days' => $plan['trial_days'],
                    'listing_quota' => $plan['listing_quota'],
                    'feature_matrix' => json_encode([
                        'featured_slots' => $featuredSlots,
                    ]),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }
    }
}
