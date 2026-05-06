<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\ListingFeatureTag;
use App\Models\ListingMedia;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ListingMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_moderator_gets_same_public_catalog_as_guest_on_listings_index(): void
    {
        $seller = User::factory()->create();
        $seller->assignRole('seller');

        $mod = User::factory()->create(['status' => 'active']);
        $mod->assignRole('moderator');

        $category = Category::create([
            'slug' => 'used-cars-staff-catalog',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        Listing::create([
            'user_id' => $seller->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Pending only',
            'status' => 'pending_review',
            'approved_at' => null,
        ]);

        $visible = Listing::create([
            'user_id' => $seller->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Public car',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        Auth::forgetGuards();
        $guestIds = collect($this->getJson('/api/v1/listings')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        Auth::forgetGuards();
        $token = $mod->createToken('test')->plainTextToken;
        $modIds = collect($this->withToken($token)->getJson('/api/v1/listings')->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([(string) $visible->public_id], $guestIds);
        $this->assertSame($guestIds, $modIds);
    }

    public function test_guest_can_only_see_approved_active_catalog(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Pending car',
            'status' => 'pending_review',
            'approved_at' => null,
        ]);

        $visible = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Live car',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/listings');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($visible->public_id));
        $this->assertCount(1, $ids);
    }

    public function test_mine_query_with_bearer_token_returns_owner_listings(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-mine',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $pending = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'My pending ad',
            'status' => 'pending_review',
            'approved_at' => null,
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/listings?mine=1');

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($pending->public_id));
        $response->assertJsonPath('data.0.status', 'pending_review');
        $this->assertTrue($response->json('data.0.can_manage'));
    }

    public function test_listings_index_returns_summary_without_description_and_single_cover(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-summary',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Toyota with pics',
            'status' => 'active',
            'approved_at' => now(),
            'description' => str_repeat('Heavy description ', 200),
        ]);

        ListingMedia::create([
            'listing_id' => $listing->id,
            'disk' => 'public',
            'path' => 'covers/a.jpg',
            'type' => 'image',
            'sort_order' => 0,
        ]);
        ListingMedia::create([
            'listing_id' => $listing->id,
            'disk' => 'public',
            'path' => 'covers/b.jpg',
            'type' => 'image',
            'sort_order' => 1,
        ]);

        $response = $this->getJson('/api/v1/listings');

        $response->assertOk();
        $row = $response->json('data.0');
        $this->assertArrayNotHasKey('description', $row);
        $this->assertSame('Toyota with pics', $row['title']);
        $this->assertCount(1, $row['media']);
        $this->assertSame('covers/a.jpg', $row['media'][0]['path']);
    }

    public function test_guest_can_fetch_visible_listing_show_by_public_id(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-show',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Road legal hatch',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/listings/'.$listing->public_id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $listing->public_id);
        $response->assertJsonPath('data.title', 'Road legal hatch');
    }

    public function test_guest_can_fetch_visible_listing_show_by_numeric_primary_key(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-show-by-id',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Also road legal',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/listings/'.$listing->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $listing->public_id);
    }

    public function test_guest_cannot_fetch_pending_listing_show(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-pending-show',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Not approved yet',
            'status' => 'pending_review',
            'approved_at' => null,
        ]);

        $response = $this->getJson('/api/v1/listings/'.$listing->public_id);

        $response->assertForbidden();
    }

    public function test_seller_patch_cannot_publish_pending_listing_by_setting_status_active(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-patch-status',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $pending = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Should stay pending',
            'status' => 'pending_review',
            'approved_at' => null,
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->patchJson('/api/v1/listings/'.$pending->public_id, ['status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $pending->refresh();

        $this->assertSame('pending_review', $pending->status);
        $this->assertNull($pending->approved_at);
    }

    public function test_listings_filter_engine_cc_from_dynamic_attributes(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-engine-cc',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Small kei',
            'status' => 'active',
            'approved_at' => now(),
            'dynamic_attributes' => ['engine_capacity' => '660cc'],
        ]);

        $mid = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Family sedan',
            'status' => 'active',
            'approved_at' => now(),
            'dynamic_attributes' => ['engine_capacity' => '1,498 cc'],
        ]);

        Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'No engine field',
            'status' => 'active',
            'approved_at' => now(),
            'dynamic_attributes' => ['source' => 'x'],
        ]);

        $query = http_build_query([
            'listing_type' => 'used_car',
            'min_engine_cc' => 1000,
            'max_engine_cc' => 1800,
        ]);

        $response = $this->getJson('/api/v1/listings?'.$query);
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');
        $this->assertCount(1, $ids);
        $this->assertTrue($ids->contains($mid->public_id));
    }

    public function test_structured_filters_and_feature_tag_facets(): void
    {
        $user = User::factory()->create();
        $user->assignRole('seller');

        $category = Category::create([
            'slug' => 'used-cars-structured-facet',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $match = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'City ABS Dhaka import',
            'status' => 'active',
            'approved_at' => now(),
            'assembly_type' => 'imported',
            'registration_region' => 'dhaka',
            'description' => 'Toyota with ABS brakes',
            'dynamic_attributes' => null,
        ]);

        ListingFeatureTag::query()->create([
            'listing_id' => $match->id,
            'tag' => 'abs',
        ]);

        Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Local Rangpur sedan',
            'status' => 'active',
            'approved_at' => now(),
            'assembly_type' => 'local',
            'registration_region' => 'rangpur',
            'dynamic_attributes' => null,
        ]);

        $query = http_build_query([
            'listing_type' => 'used_car',
            'assembly_types' => 'imported',
            'registration_regions' => 'dhaka',
            'feature_slugs' => 'abs',
        ]);
        $response = $this->getJson('/api/v1/listings?'.$query);
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');
        $this->assertCount(1, $ids);
        $this->assertTrue($ids->contains($match->public_id));

        $facetsResponse = $this->getJson('/api/v1/listings/filter-facets?listing_type=used_car');
        $facetsResponse->assertOk();
        $keys = collect($facetsResponse->json('data.feature_tags'))->pluck('key')->all();
        $this->assertContains('abs', $keys);

        $asm = collect($facetsResponse->json('data.assembly_types'))->pluck('key')->filter()->values()->all();
        $this->assertTrue(count($asm) >= 1);
        $regions = collect($facetsResponse->json('data.registration_regions'))->pluck('key')->filter()->values()->all();
        $this->assertTrue(count($regions) >= 1);
    }
}
