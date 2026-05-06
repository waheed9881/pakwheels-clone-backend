<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Services\DealerWorkspaceBootstrap;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminHrDealerProvisionEmployeeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionCatalogSeeder::class);
    }

    public function test_dealer_can_create_employee_without_existing_user_via_admin_hr_api(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'provision-dealer-hr',
            'business_name' => 'Provision HR Dealer',
        ]);

        DealerWorkspaceBootstrap::ensureInitialized($dealer);
        $dept = Department::query()->where('dealer_id', $dealer->id)->firstOrFail();

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/v1/admin/hr/employees', [
            'name' => 'Provisioned Employee',
            'email' => 'provisioned-emp@test.local',
            'password' => 'Password1!x',
            'password_confirmation' => 'Password1!x',
            'department_id' => $dept->id,
            'designation' => 'Advisor',
        ]);

        $response->assertCreated();

        $createdUser = User::query()->where('email', 'provisioned-emp@test.local')->firstOrFail();
        $this->assertTrue($createdUser->hasRole('employee'));

        $this->assertTrue(
            Employee::query()->where('user_id', $createdUser->id)->where('dealer_id', $dealer->id)->exists()
        );
    }

    public function test_dealer_can_still_link_existing_user_with_user_id(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'link-existing-dealer-hr',
            'business_name' => 'Link Existing Dealer',
        ]);

        DealerWorkspaceBootstrap::ensureInitialized($dealer);
        $dept = Department::query()->where('dealer_id', $dealer->id)->firstOrFail();

        $subject = User::factory()->create(['status' => 'active', 'email' => 'existing-link@test.local']);
        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/admin/hr/employees', [
            'user_id' => $subject->id,
            'department_id' => $dept->id,
        ])->assertCreated();

        $this->assertTrue(
            Employee::query()->where('user_id', $subject->id)->where('dealer_id', $dealer->id)->exists()
        );
    }
}
