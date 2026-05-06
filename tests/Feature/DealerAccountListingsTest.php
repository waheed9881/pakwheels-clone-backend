<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DealerAccountListingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_dealer_owner_account_includes_dealer_listings(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'listing-dash-dealer',
            'business_name' => 'Listing Dash Dealer',
        ]);

        $category = Category::create([
            'slug' => 'used-cars-dash',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        Listing::create([
            'user_id' => $owner->id,
            'dealer_id' => $dealer->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Showroom Corolla',
            'status' => 'pending_review',
            'approved_at' => null,
        ]);

        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/v1/account/dealer');

        $response->assertOk();
        $response->assertJsonPath('data.slug', 'listing-dash-dealer');
        $titles = collect($response->json('data.listings'))->pluck('title');
        $this->assertTrue($titles->contains('Showroom Corolla'));
    }
}
