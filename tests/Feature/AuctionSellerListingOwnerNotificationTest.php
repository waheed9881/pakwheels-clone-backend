<?php

namespace Tests\Feature;

use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuctionSellerListingOwnerNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /** Seller notification goes to listing owner even when another user row created the auction. */
    public function test_seller_notice_targets_listing_user_not_auction_creator(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $staffWhoPublished = User::factory()->create(['status' => 'active']);

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'seller-target-'.Str::lower(Str::random(6)),
            'business_name' => 'Seller Target Motors',
        ]);

        $category = Category::query()->create([
            'slug' => 'seller-target-cat',
            'name' => 'Cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Owner Stock Unit',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '600000.00',
        ]);

        $winner = User::factory()->create(['status' => 'active']);

        $auction = Auction::query()->create([
            'public_id' => (string) Str::uuid(),
            'dealer_id' => $dealer->id,
            'listing_id' => $listing->id,
            'created_by_user_id' => $staffWhoPublished->id,
            'starting_bid' => '100000.00',
            'bid_increment' => '5000.00',
            'reserve_price' => null,
            'status' => 'active',
            'starts_at' => null,
            'ends_at' => now()->addHour(),
            'bid_count' => 0,
        ]);

        $bid = AuctionBid::query()->create([
            'auction_id' => $auction->id,
            'user_id' => $winner->id,
            'amount' => '200000.00',
        ]);

        $auction->forceFill([
            'current_high_amount' => $bid->amount,
            'leading_bid_id' => $bid->id,
            'bid_count' => 1,
        ])->save();

        $auction->closeAsSold();

        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $owner->id)->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $winner->id)->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $staffWhoPublished->id)->count());
    }
}
