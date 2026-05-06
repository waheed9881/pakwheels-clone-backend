<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HrModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_list_hr_departments(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        Department::query()->create(['name' => 'QA Dept', 'dealer_id' => null]);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/hr/departments');

        $response->assertOk();
        $response->assertJsonStructure(['data' => ['data', 'current_page']]);
        $names = collect($response->json('data.data'))->pluck('name')->all();
        $this->assertContains('QA Dept', $names);
    }

    public function test_moderator_cannot_access_hr_api(): void
    {
        $mod = User::factory()->create(['status' => 'active']);
        $mod->assignRole('moderator');

        Sanctum::actingAs($mod);

        $this->getJson('/api/v1/admin/hr/departments')->assertForbidden();
    }

    public function test_hr_manager_can_list_hr_departments(): void
    {
        $hr = User::factory()->create(['status' => 'active']);
        $hr->assignRole('hr_manager');

        Department::query()->create(['name' => 'People Ops', 'dealer_id' => null]);

        Sanctum::actingAs($hr);

        $response = $this->getJson('/api/v1/admin/hr/departments');

        $response->assertOk();
        $names = collect($response->json('data.data'))->pluck('name')->all();
        $this->assertContains('People Ops', $names);
    }

    public function test_dealer_can_list_hr_departments(): void
    {
        $dealerUser = User::factory()->create(['status' => 'active']);
        $dealerUser->assignRole('dealer');

        $dealerProfile = Dealer::query()->create([
            'owner_user_id' => $dealerUser->id,
            'slug' => 'hr-test-dealer',
            'business_name' => 'HR Test Dealer',
        ]);

        Department::query()->create([
            'name' => 'Showroom Sales',
            'dealer_id' => $dealerProfile->id,
        ]);

        Sanctum::actingAs($dealerUser);

        $response = $this->getJson('/api/v1/admin/hr/departments');

        $response->assertOk();
        $this->assertEquals('Showroom Sales', $response->json('data.data.0.name'));
    }

    public function test_dealer_does_not_see_platform_departments(): void
    {
        Department::query()->create(['name' => 'Platform HQ', 'dealer_id' => null]);

        $dealerUser = User::factory()->create(['status' => 'active']);
        $dealerUser->assignRole('dealer');

        Dealer::query()->create([
            'owner_user_id' => $dealerUser->id,
            'slug' => 'isolated-dealer',
            'business_name' => 'Isolated Dealer',
        ]);

        Sanctum::actingAs($dealerUser);

        $response = $this->getJson('/api/v1/admin/hr/departments');

        $response->assertOk();
        $this->assertSame([], $response->json('data.data'));
    }
}
