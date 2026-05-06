<?php

namespace Database\Seeders;

use App\Models\Dealer;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewDemoSeeder extends Seeder
{
    public function run(): void
    {
        $buyers = User::query()->role('buyer')->orderBy('id')->get();
        if ($buyers->isEmpty()) {
            return;
        }

        $dealers = Dealer::query()->orderBy('id')->get();
        if ($dealers->isEmpty()) {
            return;
        }

        $samples = [
            [
                'rating' => 5,
                'title' => 'Smooth purchase experience',
                'body' => 'Staff responded quickly on WhatsApp and the listing matched the car in person.',
                'verified_purchase' => true,
            ],
            [
                'rating' => 4,
                'title' => 'Professional dealer',
                'body' => 'Paperwork was clear and they coordinated a test drive the same day.',
                'verified_purchase' => false,
            ],
            [
                'rating' => 5,
                'title' => 'Would recommend',
                'body' => 'Fair negotiation and transparent service history for the vehicle.',
                'verified_purchase' => true,
            ],
            [
                'rating' => 5,
                'title' => 'Trusted inventory',
                'body' => 'Car condition was as advertised; follow-up after sale was helpful.',
                'verified_purchase' => true,
            ],
        ];

        foreach ($dealers as $i => $dealer) {
            $buyer = $buyers[$i % $buyers->count()];
            $sample = $samples[$i % count($samples)];

            Review::query()->firstOrCreate(
                [
                    'reviewer_user_id' => $buyer->id,
                    'reviewable_type' => Dealer::class,
                    'reviewable_id' => $dealer->id,
                ],
                [
                    'rating' => $sample['rating'],
                    'title' => $sample['title'],
                    'body' => $sample['body'],
                    'verified_purchase' => $sample['verified_purchase'],
                    'approved_at' => now()->subDays($i + 1),
                ]
            );
        }
    }
}
