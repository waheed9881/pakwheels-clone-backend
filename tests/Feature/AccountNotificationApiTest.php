<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AuctionEndedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_list_and_mark_notifications(): void
    {
        $user = User::factory()->create(['status' => 'active']);

        $auction = new \App\Models\Auction([
            'public_id' => '00000000-0000-4000-8000-000000000001',
            'listing_id' => 1,
        ]);
        $auction->id = 1;

        $user->notify(new AuctionEndedNotification($auction, 'winner', 'Test car'));

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/account/notifications/unread-count')->assertOk()->assertJson(['count' => 1]);

        $list = $this->getJson('/api/v1/account/notifications')->assertOk();
        $list->assertJsonPath('meta.unread_count', 1);
        $rows = $list->json('data');
        $this->assertIsArray($rows);
        $this->assertNotEmpty($rows);
        $id = $rows[0]['id'];
        $this->assertNotEmpty($id);

        $this->postJson('/api/v1/account/notifications/'.$id.'/read')->assertOk();

        $this->getJson('/api/v1/account/notifications/unread-count')->assertOk()->assertJson(['count' => 0]);

        $this->postJson('/api/v1/account/notifications/read-all')->assertOk();
    }
}
