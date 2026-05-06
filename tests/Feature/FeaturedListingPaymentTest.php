<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\FeaturedBoostPackageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FeaturedListingPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(FeaturedBoostPackageSeeder::class);
    }

    private function makeCategory(): Category
    {
        return Category::create([
            'slug' => 'used-cars-featured-pay',
            'name' => 'Used cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    public function test_payment_intent_for_listing_requires_boost_package_slug(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');
        $category = $this->makeCategory();
        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Paywall featured',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/intents', [
            'amount' => 100,
            'method' => 'cash',
            'payable_type' => 'listing',
            'payable_id' => $listing->public_id,
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => 'listing_boost_package_slug is required when payable_type is listing.']);
    }

    public function test_payment_intent_for_listing_sets_amount_from_package_catalog(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');
        $category = $this->makeCategory();
        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Catalog priced',
            'status' => 'active',
            'approved_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/intents', [
            'amount' => 1,
            'method' => 'cash',
            'payable_type' => 'listing',
            'payable_id' => $listing->public_id,
            'listing_boost_package_slug' => 'featured_7d',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('payments', [
            'payer_user_id' => $user->id,
            'payable_type' => 'listing',
            'payable_id' => $listing->id,
            'amount' => '499.00',
            'currency' => 'BDT',
            'status' => 'pending',
        ]);

        $payment = Payment::query()->where('payer_user_id', $user->id)->firstOrFail();
        $this->assertSame('featured_7d', $payment->meta['listing_boost']['slug'] ?? null);
        $this->assertSame(7, $payment->meta['listing_boost']['duration_days'] ?? null);
    }

    public function test_stub_completion_sets_featured_until_without_touching_expires_at(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');
        $category = $this->makeCategory();

        $expiresAt = now()->addMonths(3);

        $listing = Listing::create([
            'user_id' => $user->id,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Expiry untouched',
            'status' => 'active',
            'approved_at' => now(),
            'expires_at' => $expiresAt,
            'featured' => false,
        ]);

        $payment = Payment::create([
            'payer_user_id' => $user->id,
            'payable_type' => 'listing',
            'payable_id' => $listing->id,
            'amount' => '499.00',
            'currency' => 'BDT',
            'method' => 'cash',
            'status' => 'pending',
            'meta' => [
                'listing_boost' => ['slug' => 'featured_7d', 'duration_days' => 7],
            ],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/payments/'.$payment->public_id.'/complete-stub');

        $response->assertOk()
            ->assertJsonPath('listing_boosted', true)
            ->assertJsonPath('featured_boost_days', 7);

        $listing->refresh();
        $this->assertTrue($listing->featured);
        $this->assertNotNull($listing->featured_until);
        $this->assertLessThanOrEqual(
            2,
            abs($listing->expires_at->diffInSeconds($expiresAt)),
            'listing expiry should not change after featured boost payment',
        );

        $this->assertDatabaseHas('listing_boost_orders', [
            'listing_id' => $listing->id,
            'user_id' => $user->id,
            'boost_type' => 'paid_package',
            'status' => 'completed',
        ]);
    }

    public function test_seller_cannot_mark_featured_via_store_listing(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole('seller');
        $category = $this->makeCategory();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/listings', [
            'category_id' => $category->id,
            'title' => 'Regular seller ad',
            'featured' => true,
            'urgent' => true,
        ]);

        $response->assertCreated();

        $listing = Listing::where('title', 'Regular seller ad')->firstOrFail();
        $this->assertFalse($listing->featured);
        $this->assertFalse($listing->urgent);
    }
}
