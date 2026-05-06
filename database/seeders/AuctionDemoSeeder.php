<?php

namespace Database\Seeders;

use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Demo auctions + bids on DealerProfileDemoSeeder listings (images + auction sheet URLs).
 */
class AuctionDemoSeeder extends Seeder
{
    public function run(): void
    {
        /** Listing slug => [starting_bid, increment, reserve?, sheet URL (image/PDF), bid amounts, ends days from now] */
        $configs = [
            'demo-dhaka-showroom-unit-alpha' => [
                'starting_bid' => '1850000.00',
                'bid_increment' => '50000.00',
                'reserve_price' => '2150000.00',
                'auction_sheet_url' => 'https://images.unsplash.com/photo-1619642751034-765dfdf7c58e?auto=format&fit=crop&w=1600&q=85',
                'bids' => ['1920000', '2050000', '2180000'],
                'ends_days' => 6,
            ],
            'demo-dhaka-showroom-unit-beta' => [
                'starting_bid' => '3200000.00',
                'bid_increment' => '75000.00',
                'reserve_price' => '3650000.00',
                'auction_sheet_url' => 'https://images.unsplash.com/photo-1489827904767-d09da452bab7?auto=format&fit=crop&w=1600&q=85',
                'bids' => ['3350000', '3500000'],
                'ends_days' => 4,
            ],
            'demo-dhaka-showroom-unit-gamma' => [
                'starting_bid' => '3950000.00',
                'bid_increment' => '100000.00',
                'reserve_price' => null,
                // Sample PDF (opens in new tab) + dealers often mirror a JPG; using a sharp spec-sheet style photo
                'auction_sheet_url' => 'https://images.unsplash.com/photo-1502877338535-766e1452684a?auto=format&fit=crop&w=1600&q=85',
                'bids' => ['4100000', '4300000', '4550000', '4700000'],
                'ends_days' => 8,
            ],
        ];

        $buyers = User::query()
            ->whereIn('email', [
                'buyer1@banglarchaka.test',
                'buyer2@banglarchaka.test',
                'buyer3@banglarchaka.test',
                'buyer4@banglarchaka.test',
            ])
            ->orderBy('id')
            ->get();

        if ($buyers->isEmpty()) {
            $this->command?->warn('AuctionDemoSeeder: no demo buyers — run BuyerAccountsSeeder first.');

            return;
        }

        foreach ($configs as $slug => $cfg) {
            $listing = Listing::query()->where('slug', $slug)->first();
            if ($listing === null || $listing->dealer_id === null) {
                $this->command?->warn("AuctionDemoSeeder: listing {$slug} missing — run DealerProfileDemoSeeder.");

                continue;
            }

            if (! $listing->approved_at || $listing->status !== 'active') {
                continue;
            }

            if (Auction::query()->where('listing_id', $listing->id)->exists()) {
                $this->command?->info("AuctionDemoSeeder: auction already exists for {$slug}, skipping.");

                continue;
            }

            $endsAt = now()->addDays((int) $cfg['ends_days']);

            $auction = Auction::create([
                // DatabaseSeeder uses WithoutModelEvents — model boot (UUID) does not run during seed.
                'public_id' => (string) Str::uuid(),
                'dealer_id' => $listing->dealer_id,
                'listing_id' => $listing->id,
                'created_by_user_id' => $listing->user_id,
                'starting_bid' => $cfg['starting_bid'],
                'bid_increment' => $cfg['bid_increment'],
                'reserve_price' => $cfg['reserve_price'],
                'auction_sheet_url' => $cfg['auction_sheet_url'],
                'status' => 'active',
                'starts_at' => null,
                'ends_at' => $endsAt,
                'current_high_amount' => null,
                'leading_bid_id' => null,
                'bid_count' => 0,
            ]);

            $lastBid = null;
            $buyerIdx = 0;
            foreach ($cfg['bids'] as $amountStr) {
                $buyer = $buyers[$buyerIdx % $buyers->count()];
                $buyerIdx++;

                $lastBid = AuctionBid::create([
                    'auction_id' => $auction->id,
                    'user_id' => $buyer->id,
                    'amount' => $amountStr,
                ]);

                $auction->current_high_amount = $amountStr;
                $auction->leading_bid_id = $lastBid->id;
                $auction->bid_count = ((int) $auction->bid_count) + 1;
                $auction->save();
            }

            $this->command?->info("AuctionDemoSeeder: {$slug} — auction {$auction->public_id}, bids: {$auction->bid_count}.");
        }
    }
}
