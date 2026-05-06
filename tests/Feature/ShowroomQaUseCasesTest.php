<?php

namespace Tests\Feature;

use App\Models\Auction;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Department;
use App\Models\Listing;
use App\Models\User;
use App\Services\DealerWorkspaceBootstrap;
use Carbon\Carbon;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QA scenarios for showroom staff, payroll, auctions, bids, and notifications.
 */
class ShowroomQaUseCasesTest extends TestCase
{
    use RefreshDatabase;

    private function forgetAuthenticatedUsersOnAllGuards(): void
    {
        $auth = $this->app['auth'];

        foreach (array_keys(config('auth.guards')) as $name) {
            $auth->guard($name)->forgetUser();
        }
    }

    private function ownerLoginToken(User $owner, string $plainPassword): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $owner->email,
            'password' => $plainPassword,
        ])->assertOk()->json('token');
    }

    /** @return array{0: User, 1: Dealer, 2: Category} */
    private function dealerWithCategory(string $ownerEmail, string $ownerPassword, string $slug): array
    {
        $owner = User::factory()->create([
            'status' => 'active',
            'email' => $ownerEmail,
            'password' => Hash::make($ownerPassword),
        ]);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => $slug,
            'business_name' => 'QA '.$slug,
        ]);
        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $category = Category::query()->create([
            'slug' => $slug.'-cat',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        return [$owner, $dealer, $category];
    }

    private function approvedVehicleListing(Dealer $dealer, User $seller, Category $category, array $overrides = []): Listing
    {
        return Listing::query()->create(array_merge([
            'user_id' => $seller->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'QA listing',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '500000.00',
        ], $overrides));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionCatalogSeeder::class);
    }

    public function test_removed_showroom_staff_gets_404_on_dealer_desk(): void
    {
        [$owner, $dealer, ] = $this->dealerWithCategory('qa-owner-remove@test.local', 'RemoveOwn1!xx', 'qa-remove-staff');
        $ownerToken = $this->ownerLoginToken($owner, 'RemoveOwn1!xx');

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/staff', [
            'name' => 'Temp Staff',
            'email' => 'qa-removed-staff@test.local',
            'password' => 'RemovedStf1!xx',
            'password_confirmation' => 'RemovedStf1!xx',
            'role_title' => 'Sales',
        ])->assertCreated();

        $staffId = User::query()->where('email', 'qa-removed-staff@test.local')->value('id');
        $this->assertNotNull($staffId);

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($ownerToken)->deleteJson("/api/v1/account/dealer/staff/{$staffId}")->assertOk();

        $this->forgetAuthenticatedUsersOnAllGuards();
        $staffTok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'qa-removed-staff@test.local',
            'password' => 'RemovedStf1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($staffTok)->getJson('/api/v1/account/dealer')->assertStatus(404)
            ->assertJsonFragment(['message' => 'No dealer profile yet.']);
    }

    public function test_staff_invite_validation_fails_when_email_already_registered(): void
    {
        User::factory()->create([
            'status' => 'active',
            'email' => 'existing-user@test.local',
            'password' => Hash::make('Existing1!xx'),
        ]);

        [$owner, , ] = $this->dealerWithCategory('qa-owner-dup@test.local', 'DupOwn1!xx', 'qa-dup-email');
        $ownerToken = $this->ownerLoginToken($owner, 'DupOwn1!xx');

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/staff', [
            'name' => 'Should Fail',
            'email' => 'existing-user@test.local',
            'password' => 'NewStaff1!xx',
            'password_confirmation' => 'NewStaff1!xx',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_payroll_employee_cannot_bid_on_own_showroom_auction(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-payroll-bid-owner@test.local', 'PayBidOwn1!xx', 'qa-payroll-bid');
        $dept = Department::query()->where('dealer_id', $dealer->id)->firstOrFail();
        $ownerToken = $this->ownerLoginToken($owner, 'PayBidOwn1!xx');

        $this->withToken($ownerToken)->postJson('/api/v1/admin/hr/employees', [
            'name' => 'Payroll Bidder',
            'email' => 'payroll-bidder@test.local',
            'password' => 'PayrollBid1!xx',
            'password_confirmation' => 'PayrollBid1!xx',
            'department_id' => $dept->id,
        ])->assertCreated();

        $listing = $this->approvedVehicleListing($dealer, $owner, $category, ['title' => 'Payroll block unit']);

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 80000,
            'duration_minutes' => 240,
        ])->assertCreated();

        $auctionId = Auction::query()->where('listing_id', $listing->id)->value('public_id');

        $payTok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'payroll-bidder@test.local',
            'password' => 'PayrollBid1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($payTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 85000,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Showroom team members cannot bid on auctions from their own dealership.']);
    }

    public function test_second_live_auction_on_same_listing_is_rejected(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-two-auctions@test.local', 'TwoAucOwn1!xx', 'qa-two-auctions');
        $ownerToken = $this->ownerLoginToken($owner, 'TwoAucOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 90000,
            'duration_minutes' => 180,
        ])->assertCreated();

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 91000,
            'duration_minutes' => 180,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'This vehicle already has a live auction.']);
    }

    public function test_auction_rejected_when_listing_not_approved(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-unapproved@test.local', 'UnappOwn1!xx', 'qa-unapproved');
        $ownerToken = $this->ownerLoginToken($owner, 'UnappOwn1!xx');

        $listing = $this->approvedVehicleListing($dealer, $owner, $category, [
            'approved_at' => null,
            'title' => 'Pending moderation',
        ]);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 70000,
            'duration_minutes' => 180,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Approve the listing before starting an auction.']);
    }

    public function test_auction_rejected_when_listing_not_active(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-inactive-list@test.local', 'InactOwn1!xx', 'qa-inactive-list');
        $ownerToken = $this->ownerLoginToken($owner, 'InactOwn1!xx');

        $listing = $this->approvedVehicleListing($dealer, $owner, $category, [
            'status' => 'draft',
            'title' => 'Draft vehicle',
        ]);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 70000,
            'duration_minutes' => 180,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Only active listings can be auctioned.']);
    }

    public function test_auction_rejected_when_vehicle_type_not_supported(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-boat@test.local', 'BoatOwn1!xx', 'qa-boat-auction');
        $ownerToken = $this->ownerLoginToken($owner, 'BoatOwn1!xx');

        $listing = $this->approvedVehicleListing($dealer, $owner, $category, [
            'listing_type' => 'motorcycle',
            'title' => 'Motorbike unit',
        ]);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 70000,
            'duration_minutes' => 180,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Auctions are supported for passenger vehicles only.']);
    }

    public function test_auction_rejected_when_end_time_not_far_enough_ahead(): void
    {
        $this->travelTo(Carbon::parse('2026-05-07 12:00:00'));

        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-short-end@test.local', 'ShortEndOwn1!xx', 'qa-short-end');
        $ownerToken = $this->ownerLoginToken($owner, 'ShortEndOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 50000,
            'ends_at' => Carbon::parse('2026-05-07 12:10:00')->toIso8601String(),
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'End time must be at least 15 minutes from now.']);

        $this->travelBack();
    }

    public function test_auction_rejected_when_reserve_below_starting_bid(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-reserve@test.local', 'ResOwn1!xx', 'qa-reserve');
        $ownerToken = $this->ownerLoginToken($owner, 'ResOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 100000,
            'reserve_price' => 50000,
            'duration_minutes' => 120,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Reserve price cannot be below the starting bid.']);
    }

    public function test_scheduled_auction_rejects_bids_until_start_time_then_accepts(): void
    {
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));

        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-sched@test.local', 'SchedOwn1!xx', 'qa-sched-auction');
        $ownerToken = $this->ownerLoginToken($owner, 'SchedOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 60000,
            'bid_increment' => 1000,
            'starts_at' => Carbon::parse('2026-06-01 11:00:00')->toIso8601String(),
            'duration_minutes' => 120,
        ])->assertCreated();

        $auctionId = Auction::query()->where('listing_id', $listing->id)->value('public_id');

        $buyer = User::factory()->create([
            'status' => 'active',
            'email' => 'qa-sched-buyer@test.local',
            'password' => Hash::make('SchedBuy1!xx'),
        ]);
        $buyer->assignRole('buyer');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $buyTok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'qa-sched-buyer@test.local',
            'password' => 'SchedBuy1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 60000,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'This auction is not accepting bids right now.']);

        $this->travelTo(Carbon::parse('2026-06-01 11:05:00'));

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 60000,
        ])->assertCreated();

        $this->travelBack();
    }

    public function test_cancelled_auction_rejects_new_bids(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-cancel@test.local', 'CancelOwn1!xx', 'qa-cancel-auction');
        $ownerToken = $this->ownerLoginToken($owner, 'CancelOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 40000,
            'duration_minutes' => 180,
        ])->assertCreated();

        $auctionId = Auction::query()->where('listing_id', $listing->id)->value('public_id');

        $buyer = User::factory()->create([
            'status' => 'active',
            'email' => 'qa-cancel-buyer@test.local',
            'password' => Hash::make('CancelBuy1!xx'),
        ]);
        $buyer->assignRole('buyer');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($ownerToken)->postJson("/api/v1/account/dealer/auctions/{$auctionId}/cancel")->assertOk();

        $buyTok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'qa-cancel-buyer@test.local',
            'password' => 'CancelBuy1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 45000,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'This auction is not accepting bids right now.']);
    }

    public function test_bid_rejected_when_below_minimum_next_amount(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-min-bid@test.local', 'MinBidOwn1!xx', 'qa-min-bid');
        $ownerToken = $this->ownerLoginToken($owner, 'MinBidOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 100000,
            'bid_increment' => 5000,
            'duration_minutes' => 180,
        ])->assertCreated();

        $auctionId = Auction::query()->where('listing_id', $listing->id)->value('public_id');

        $buyer = User::factory()->create([
            'status' => 'active',
            'email' => 'qa-min-buyer@test.local',
            'password' => Hash::make('MinBuy1!xx'),
        ]);
        $buyer->assignRole('buyer');

        $buyTok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'qa-min-buyer@test.local',
            'password' => 'MinBuy1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 99999,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Bid must be at least 100000.00.']);

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 100000,
        ])->assertCreated();

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 104000,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'Bid must be at least 105000.00.']);
    }

    public function test_notifications_mark_all_read_clears_unread_count(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
            'email' => 'qa-notify@test.local',
            'password' => Hash::make('NotifyUsr1!xx'),
        ]);
        $user->assignRole('buyer');

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'Tests\\Support\\DummyNotification',
            'notifiable_type' => 'user',
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'QA ping']),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tok = $this->ownerLoginToken($user, 'NotifyUsr1!xx');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($tok)->getJson('/api/v1/account/notifications/unread-count')->assertOk()
            ->assertJson(['count' => 1]);

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($tok)->postJson('/api/v1/account/notifications/read-all')->assertOk();

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($tok)->getJson('/api/v1/account/notifications/unread-count')->assertOk()
            ->assertJson(['count' => 0]);
    }

    public function test_reserve_met_closes_auction_immediately_and_blocks_extra_bids(): void
    {
        [$owner, $dealer, $category] = $this->dealerWithCategory('qa-reserve-hit@test.local', 'ResHitOwn1!xx', 'qa-reserve-hit');
        $ownerToken = $this->ownerLoginToken($owner, 'ResHitOwn1!xx');
        $listing = $this->approvedVehicleListing($dealer, $owner, $category);

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 80000,
            'reserve_price' => 90000,
            'bid_increment' => 5000,
            'duration_minutes' => 240,
        ])->assertCreated();

        $auctionId = Auction::query()->where('listing_id', $listing->id)->value('public_id');

        $buyer = User::factory()->create([
            'status' => 'active',
            'email' => 'qa-reserve-buyer@test.local',
            'password' => Hash::make('ResHitBuy1!xx'),
        ]);
        $buyer->assignRole('buyer');

        $buyTok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'qa-reserve-buyer@test.local',
            'password' => 'ResHitBuy1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 90000,
        ])->assertCreated();

        $auction = Auction::query()->where('public_id', $auctionId)->firstOrFail();
        $this->assertSame('ended', $auction->status);

        $this->forgetAuthenticatedUsersOnAllGuards();
        $this->withToken($buyTok)->postJson("/api/v1/auctions/{$auctionId}/bids", [
            'amount' => 95000,
        ])->assertStatus(422)
            ->assertJsonFragment(['message' => 'This auction is not accepting bids right now.']);
    }
}
