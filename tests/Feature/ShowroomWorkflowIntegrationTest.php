<?php

namespace Tests\Feature;

use App\Models\Auction;
use App\Models\Category;
use App\Models\Dealer;
use App\Models\Department;
use App\Models\DealerStaff;
use App\Models\Employee;
use App\Models\Listing;
use App\Models\User;
use App\Services\DealerWorkspaceBootstrap;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Flow-oriented regression tests: one realistic showroom journey per scenario.
 */
class ShowroomWorkflowIntegrationTest extends TestCase
{
    use RefreshDatabase;

    /** Sanctum resolves `auth:sanctum` by checking the web guard before Bearer tokens; flush between multi-user flows. */
    private function forgetAuthenticatedUsersOnAllGuards(): void
    {
        $auth = $this->app['auth'];

        foreach (array_keys(config('auth.guards')) as $name) {
            $auth->guard($name)->forgetUser();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionCatalogSeeder::class);
    }

    /** Dealer owner → POST staff → staff logs in → GET dealer profile (staff are not owners). */
    public function test_staff_login_loads_dealer_profile_after_portal_invite(): void
    {
        $owner = User::factory()->create([
            'status' => 'active',
            'email' => 'flow-owner@test.local',
            'password' => Hash::make('FlowOwner1!xx'),
        ]);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'flow-showroom',
            'business_name' => 'Flow Motors',
        ]);
        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'flow-owner@test.local',
            'password' => 'FlowOwner1!xx',
        ])->assertOk()->json('token');

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/staff', [
            'name' => 'Flow Staff',
            'email' => 'flow-staff@test.local',
            'password' => 'FlowStaff1!xx',
            'password_confirmation' => 'FlowStaff1!xx',
            'role_title' => 'Sales',
        ])->assertCreated();

        $this->forgetAuthenticatedUsersOnAllGuards();

        $staffLogin = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'flow-staff@test.local',
            'password' => 'FlowStaff1!xx',
        ]);
        $staffLogin->assertOk();
        $staffToken = $staffLogin->json('token');
        $this->assertNotEmpty($staffToken);

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->withToken($staffToken)->getJson('/api/v1/account/dealer')->assertOk()
            ->assertJsonPath('data.slug', $dealer->slug)
            ->assertJsonPath('data.business_name', 'Flow Motors');
    }

    /** Auction published → buyer bids → hammer → winner + creator DB notifications; showroom staff cannot bid own lot. */
    public function test_auction_sale_notifies_buyer_and_creator_staff_blocked_from_bidding(): void
    {
        $owner = User::factory()->create([
            'status' => 'active',
            'email' => 'auction-owner@test.local',
            'password' => Hash::make('AuctionOwn1!xx'),
        ]);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'auction-flow-dealer',
            'business_name' => 'Auction Flow Dealer',
        ]);
        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $category = Category::query()->create([
            'slug' => 'auction-flow-cat',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Auction Flow Unit',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '900000.00',
        ]);

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'auction-owner@test.local',
            'password' => 'AuctionOwn1!xx',
        ])->assertOk()->json('token');

        $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/staff', [
            'name' => 'Auction Staff',
            'email' => 'auction-staff@test.local',
            'password' => 'AuctionStf1!xx',
            'password_confirmation' => 'AuctionStf1!xx',
        ])->assertCreated();

        $this->forgetAuthenticatedUsersOnAllGuards();

        $staffLoginRes = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'auction-staff@test.local',
            'password' => 'AuctionStf1!xx',
        ])->assertOk();

        $staffUserId = $staffLoginRes->json('user.id');
        $staffToken = $staffLoginRes->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();

        $auctionRes = $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 100000,
            'bid_increment' => 5000,
            'duration_minutes' => 120,
        ]);
        $auctionRes->assertCreated();
        $auctionPublicId = $auctionRes->json('data.id');
        $this->assertNotEmpty($auctionPublicId);

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->assertSame(
            $staffUserId,
            $this->withToken($staffToken)->getJson('/api/v1/auth/me')->assertOk()->json('id')
        );

        $staffAuctions = $this->withToken($staffToken)->getJson('/api/v1/account/dealer/auctions')->assertOk();
        $staffIds = collect($staffAuctions->json('data'))->pluck('id')->filter()->values()->all();
        $this->assertContains($auctionPublicId, $staffIds);

        $buyer = User::factory()->create([
            'status' => 'active',
            'email' => 'auction-buyer@test.local',
            'password' => Hash::make('AuctionBuy1!xx'),
        ]);
        $buyer->assignRole('buyer');

        $this->forgetAuthenticatedUsersOnAllGuards();

        $buyerToken = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'auction-buyer@test.local',
            'password' => 'AuctionBuy1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->assertSame($buyer->id, $this->withToken($buyerToken)->getJson('/api/v1/auth/me')->assertOk()->json('id'));

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->withToken($staffToken)->postJson("/api/v1/auctions/{$auctionPublicId}/bids", [
            'amount' => 150000,
        ])->assertStatus(422);

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->withToken($buyerToken)->postJson("/api/v1/auctions/{$auctionPublicId}/bids", [
            'amount' => 150000,
        ])->assertCreated();

        $auction = Auction::query()->where('public_id', $auctionPublicId)->firstOrFail();
        $auction->closeAsSold();

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $buyer->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $owner->id)->count());

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->withToken($buyerToken)->getJson('/api/v1/account/notifications/unread-count')->assertOk()->assertJson(['count' => 1]);

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->withToken($ownerToken)->getJson('/api/v1/account/notifications/unread-count')->assertOk()->assertJson(['count' => 1]);
    }

    /** HR-provisioned employee (payroll row only, no DealerStaff) still resolves dealer desk + auction index. */
    public function test_hr_provisioned_employee_without_dealer_staff_sees_auctions_desk(): void
    {
        $owner = User::factory()->create([
            'status' => 'active',
            'email' => 'hr-desk-owner@test.local',
            'password' => Hash::make('HrDeskOwn1!xx'),
        ]);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'hr-only-desk',
            'business_name' => 'HR Only Desk',
        ]);
        DealerWorkspaceBootstrap::ensureInitialized($dealer);
        $dept = Department::query()->where('dealer_id', $dealer->id)->firstOrFail();

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'hr-desk-owner@test.local',
            'password' => 'HrDeskOwn1!xx',
        ])->assertOk()->json('token');

        $this->withToken($ownerToken)->postJson('/api/v1/admin/hr/employees', [
            'name' => 'Payroll Only',
            'email' => 'payroll-only@test.local',
            'password' => 'PayrollOnly1!xx',
            'password_confirmation' => 'PayrollOnly1!xx',
            'department_id' => $dept->id,
        ])->assertCreated();

        $payrollUser = User::query()->where('email', 'payroll-only@test.local')->firstOrFail();

        $this->assertFalse(
            DealerStaff::query()->where('user_id', $payrollUser->id)->exists(),
            'HR-only hire should not create a DealerStaff row (payroll uses Employee.dealer_id only).'
        );

        // HR path still creates Employee linked to dealer — no DealerStaff link required for payroll-only hires.
        $this->assertTrue(
            Employee::query()->where('user_id', $payrollUser->id)->where('dealer_id', $dealer->id)->exists()
        );

        $this->forgetAuthenticatedUsersOnAllGuards();

        $tok = $this->withoutToken()->postJson('/api/v1/auth/login', [
            'email' => 'payroll-only@test.local',
            'password' => 'PayrollOnly1!xx',
        ])->assertOk()->json('token');

        $this->forgetAuthenticatedUsersOnAllGuards();

        $this->withToken($tok)->getJson('/api/v1/account/dealer')->assertOk()->assertJsonPath('data.slug', $dealer->slug);

        $category = Category::query()->create([
            'slug' => 'hr-only-cat',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Desk listing',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '800000.00',
        ]);

        $this->forgetAuthenticatedUsersOnAllGuards();

        $auctionRes = $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 100000,
            'duration_minutes' => 180,
        ]);
        $auctionRes->assertCreated();
        $auctionPublicId = $auctionRes->json('data.id');

        $this->forgetAuthenticatedUsersOnAllGuards();

        $desk = $this->withToken($tok)->getJson('/api/v1/account/dealer/auctions')->assertOk();
        $ids = collect($desk->json('data'))->pluck('id')->all();
        $this->assertContains($auctionPublicId, $ids);
    }

    public function test_owner_can_publish_showroom_auction_without_staff_invite(): void
    {
        $owner = User::factory()->create([
            'status' => 'active',
            'email' => 'solo-auction-owner@test.local',
            'password' => Hash::make('SoloOwn1!xx'),
        ]);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'solo-auction-dealer',
            'business_name' => 'Solo Auction Dealer',
        ]);
        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $category = Category::query()->create([
            'slug' => 'solo-auction-cat',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::query()->create([
            'user_id' => $owner->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Solo Auction Unit',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '900000.00',
        ]);

        $ownerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'solo-auction-owner@test.local',
            'password' => 'SoloOwn1!xx',
        ])->assertOk()->json('token');

        $auctionRes = $this->withToken($ownerToken)->postJson('/api/v1/account/dealer/auctions', [
            'listing_public_id' => $listing->public_id,
            'starting_bid' => 100000,
            'bid_increment' => 5000,
            'duration_minutes' => 120,
        ]);

        $auctionRes->assertCreated();
    }
}
