<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ModerationQueueApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_moderator_can_request_queue_with_status_all_filter(): void
    {
        $mod = User::factory()->create(['status' => 'active']);
        $mod->assignRole('moderator');

        Sanctum::actingAs($mod);

        $this->getJson('/api/v1/admin/moderation-queue?status=all')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data']]);
    }
}
