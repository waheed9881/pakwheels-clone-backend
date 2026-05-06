<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AdminListingModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function createCategory(): Category
    {
        return Category::create([
            'slug' => 'used-cars-admin-mod',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    public function test_moderator_can_list_disable_and_guest_catalog_excludes_disabled(): void
    {
        $seller = User::factory()->create(['status' => 'active']);
        $seller->assignRole('seller');

        $category = $this->createCategory();

        $live = Listing::create([
            'user_id' => $seller->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Live car',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        $mod = User::factory()->create(['status' => 'active']);
        $mod->assignRole('moderator');
        $token = $mod->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/admin/listings')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'status']]]);

        $this->withToken($token)
            ->postJson('/api/v1/admin/listings/'.$live->public_id.'/disable')
            ->assertOk();

        $live->refresh();
        $this->assertSame('disabled', $live->status);

        Auth::forgetGuards();

        $listingPayload = $this->flushHeaders()->withHeaders(['Accept' => 'application/json'])->getJson('/api/v1/listings')->assertOk()->json();
        $rows = isset($listingPayload['data'][0]) && is_array($listingPayload['data'][0])
            ? $listingPayload['data']
            : data_get($listingPayload, 'data.data', []);
        $catalogIds = collect($rows)->pluck('id');
        $this->assertSame('disabled', $live->fresh()->status);
        $this->assertFalse($catalogIds->contains((string) $live->public_id));
    }

    public function test_moderator_can_enable_then_listing_returns_to_catalog_when_previously_approved(): void
    {
        $seller = User::factory()->create(['status' => 'active']);
        $seller->assignRole('seller');
        $category = $this->createCategory();

        $listing = Listing::create([
            'user_id' => $seller->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Toggle car',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        $mod = User::factory()->create(['status' => 'active']);
        $mod->assignRole('moderator');
        $token = $mod->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/admin/listings/'.$listing->public_id.'/disable')
            ->assertOk();
        $listing->refresh();
        $this->assertSame('disabled', $listing->status);

        $this->withToken($token)
            ->postJson('/api/v1/admin/listings/'.$listing->public_id.'/enable')
            ->assertOk();
        $listing->refresh();
        $this->assertSame('active', $listing->status);

        Auth::forgetGuards();

        $listingPayload = $this->flushHeaders()->withHeaders(['Accept' => 'application/json'])->getJson('/api/v1/listings')->assertOk()->json();
        $rows = isset($listingPayload['data'][0]) && is_array($listingPayload['data'][0])
            ? $listingPayload['data']
            : data_get($listingPayload, 'data.data', []);
        $catalogIds = collect($rows)->pluck('id');
        $this->assertTrue($catalogIds->contains($listing->public_id));
    }
}
