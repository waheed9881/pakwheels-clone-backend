<?php

namespace Tests\Feature;

use App\Models\Auction;
use App\Models\AuctionBid;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\AuctionEndedNotification;
use App\Services\Auctions\AuctionCompletionNotifier;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuctionCompletionNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /** @return array{0: Dealer, 1: Category} */
    private function dealerAndCategory(): array
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'auction-notify-'.Str::lower(Str::random(6)),
            'business_name' => 'Notify Motors',
        ]);

        $category = Category::query()->create([
            'slug' => 'cars-'.Str::lower(Str::random(6)),
            'name' => 'Cars',
            'listing_type' => 'used_car',
        ]);

        return [$dealer, $category];
    }

    public function test_completed_sale_notifies_winner_and_creator_once(): void
    {
        [$dealer, $category] = $this->dealerAndCategory();

        $creator = User::factory()->create();
        $winner = User::factory()->create();

        $listing = Listing::query()->create([
            'user_id' => $creator->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Notify listing',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '500000.00',
        ]);

        $auction = Auction::query()->create([
            'public_id' => (string) Str::uuid(),
            'dealer_id' => $dealer->id,
            'listing_id' => $listing->id,
            'created_by_user_id' => $creator->id,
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
            'amount' => '150000.00',
        ]);

        $auction->forceFill([
            'current_high_amount' => $bid->amount,
            'leading_bid_id' => $bid->id,
            'bid_count' => 1,
        ])->save();

        $auction->closeAsSold();

        $this->assertNotNull($auction->fresh()->completion_notified_at);

        $rows = \Illuminate\Support\Facades\DB::table('notifications')
            ->where('type', AuctionEndedNotification::class)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(
            [$winner->id, $creator->id],
            $rows->pluck('notifiable_id')->map(static fn ($id) => (int) $id)->all(),
        );

        app(AuctionCompletionNotifier::class)->notifyStakeholders($auction->fresh());

        $this->assertSame(2, \Illuminate\Support\Facades\DB::table('notifications')->count());
    }

    public function test_same_user_as_winner_and_creator_receives_single_notice(): void
    {
        [$dealer, $category] = $this->dealerAndCategory();

        $actor = User::factory()->create();

        $listing = Listing::query()->create([
            'user_id' => $actor->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Self bid listing',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '500000.00',
        ]);

        $auction = Auction::query()->create([
            'public_id' => (string) Str::uuid(),
            'dealer_id' => $dealer->id,
            'listing_id' => $listing->id,
            'created_by_user_id' => $actor->id,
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
            'user_id' => $actor->id,
            'amount' => '150000.00',
        ]);

        $auction->forceFill([
            'current_high_amount' => $bid->amount,
            'leading_bid_id' => $bid->id,
            'bid_count' => 1,
        ])->save();

        $auction->closeAsSold();

        $this->assertDatabaseCount('notifications', 1);

        $row = \Illuminate\Support\Facades\DB::table('notifications')->first();
        $this->assertNotNull($row);
        $this->assertStringContainsString('Auction closed', (string) $row->data);
    }

    public function test_no_sale_completed_sends_no_notifications(): void
    {
        [$dealer, $category] = $this->dealerAndCategory();

        $creator = User::factory()->create();

        $listing = Listing::query()->create([
            'user_id' => $creator->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Reserve listing',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '500000.00',
        ]);

        $auction = Auction::query()->create([
            'public_id' => (string) Str::uuid(),
            'dealer_id' => $dealer->id,
            'listing_id' => $listing->id,
            'created_by_user_id' => $creator->id,
            'starting_bid' => '100000.00',
            'bid_increment' => '5000.00',
            'reserve_price' => '300000.00',
            'status' => 'ended',
            'starts_at' => null,
            'ends_at' => now()->subMinute(),
            'current_high_amount' => '150000.00',
            'bid_count' => 1,
        ]);

        app(AuctionCompletionNotifier::class)->notifyStakeholders($auction);

        $this->assertDatabaseCount('notifications', 0);
    }
}
