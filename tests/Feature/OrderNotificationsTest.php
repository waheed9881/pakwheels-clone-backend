<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\OrderPlacedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_placing_order_notifies_buyer_and_seller(): void
    {
        $seller = User::factory()->create(['status' => 'active']);
        $seller->assignRole('seller');

        $buyer = User::factory()->create(['status' => 'active']);
        $buyer->assignRole('buyer');

        $category = Category::query()->create([
            'slug' => 'order-notify-cat',
            'name' => 'Cars',
            'listing_type' => 'used_car',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $listing = Listing::query()->create([
            'user_id' => $seller->id,
            'dealer_id' => null,
            'category_id' => $category->id,
            'listing_type' => 'used_car',
            'title' => 'Order Notify Unit',
            'status' => 'active',
            'approved_at' => now(),
            'price' => '750000.00',
        ]);

        Sanctum::actingAs($buyer);

        $this->postJson('/api/v1/orders', [
            'lines' => [
                ['listing_id' => $listing->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $this->assertSame(2, \Illuminate\Support\Facades\DB::table('notifications')->where('type', OrderPlacedNotification::class)->count());

        $buyerIds = \Illuminate\Support\Facades\DB::table('notifications')
            ->where('type', OrderPlacedNotification::class)
            ->where('notifiable_id', $buyer->id)
            ->count();
        $sellerIds = \Illuminate\Support\Facades\DB::table('notifications')
            ->where('type', OrderPlacedNotification::class)
            ->where('notifiable_id', $seller->id)
            ->count();

        $this->assertSame(1, $buyerIds);
        $this->assertSame(1, $sellerIds);
    }
}
