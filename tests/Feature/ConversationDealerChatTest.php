<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Dealer;
use App\Models\DealerStaff;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConversationDealerChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_buyer_can_start_showroom_conversation_with_dealer_slug(): void
    {
        $buyer = User::factory()->create(['status' => 'active']);
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'showroom-chat-dealer',
            'business_name' => 'Showroom Chat Motors',
        ]);

        Sanctum::actingAs($buyer);

        $dealerId = Dealer::query()->where('slug', 'showroom-chat-dealer')->value('id');

        $response = $this->postJson('/api/v1/conversations', [
            'dealer_slug' => 'showroom-chat-dealer',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.dealer_id', $dealerId);
        $response->assertJsonPath('data.listing_id', null);

        $this->assertSame(1, Conversation::query()->whereNull('listing_id')->count());
    }

    public function test_dealer_owner_sees_showroom_thread_without_being_required_as_second_participant_record_only(): void
    {
        $buyer = User::factory()->create(['status' => 'active']);
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'inbox-dealer',
            'business_name' => 'Inbox Motors',
        ]);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/conversations', ['dealer_slug' => 'inbox-dealer'])->assertCreated();

        Sanctum::actingAs($owner);
        $list = $this->getJson('/api/v1/conversations');

        $list->assertOk();
        $titles = collect($list->json('data.data'))->pluck('subject')->filter();
        $this->assertTrue($titles->contains(fn ($s) => str_contains((string) $s, 'Inbox Motors')));
    }

    public function test_linked_staff_cannot_open_buyer_showroom_thread_with_own_dealer(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'staff-dealer',
            'business_name' => 'Staff Dealer',
        ]);

        DealerStaff::query()->create([
            'dealer_id' => $dealer->id,
            'user_id' => $staff->id,
            'role_title' => 'Sales',
        ]);

        Sanctum::actingAs($staff);

        $this->postJson('/api/v1/conversations', ['dealer_slug' => 'staff-dealer'])
            ->assertStatus(422);
    }
}
