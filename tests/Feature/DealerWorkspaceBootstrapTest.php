<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Dealer;
use App\Models\DealerBranch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DealerWorkspaceBootstrap;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DealerWorkspaceBootstrapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionCatalogSeeder::class);
    }

    public function test_creating_dealer_profile_bootstraps_hr_finance_workspace(): void
    {
        $owner = User::factory()->create(['status' => 'active']);

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/v1/account/dealer', [
            'business_name' => 'Bootstrap Motors',
        ]);

        $response->assertCreated();

        $dealer = Dealer::query()->where('owner_user_id', $owner->id)->firstOrFail();

        $this->assertSame(3, Department::query()->where('dealer_id', $dealer->id)->count());
        $this->assertSame(4, ChartOfAccount::query()->where('dealer_id', $dealer->id)->count());

        $this->assertFalse(
            Employee::query()->where('user_id', $owner->id)->where('dealer_id', $dealer->id)->exists(),
            'Showroom owner is a Dealer principal, not an Employee payroll row.'
        );

        $warehouse = Warehouse::query()->where('dealer_id', $dealer->id)->firstOrFail();
        $this->assertSame('Main warehouse', $warehouse->name);
        $this->assertNull($warehouse->branch_id);

        $owner->refresh();
        $this->assertTrue($owner->hasRole('dealer'));
    }

    public function test_linking_showroom_staff_creates_matching_hr_employee(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'staff-sync-dealer',
            'business_name' => 'Staff Sync Dealer',
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/v1/account/dealer/staff', [
            'name' => 'Showroom Staff',
            'email' => 'staff-sync@test.local',
            'password' => 'Password1!x',
            'password_confirmation' => 'Password1!x',
            'role_title' => 'Sales Advisor',
        ]);

        $response->assertCreated();

        $staff = User::query()->where('email', 'staff-sync@test.local')->firstOrFail();
        $this->assertTrue($staff->hasRole('employee'));

        $this->assertTrue(
            Warehouse::query()
                ->where('dealer_id', $dealer->id)
                ->where('name', 'Main warehouse')
                ->exists()
        );

        $employee = Employee::query()
            ->where('user_id', $staff->id)
            ->where('dealer_id', $dealer->id)
            ->firstOrFail();

        $this->assertSame('Sales Advisor', $employee->designation);
        $this->assertNotNull($employee->department_id);

        $this->deleteJson('/api/v1/account/dealer/staff/'.$staff->id)->assertOk();

        $this->assertFalse(
            Employee::query()
                ->where('user_id', $staff->id)
                ->where('dealer_id', $dealer->id)
                ->exists()
        );
    }

    public function test_showroom_owner_cannot_be_created_as_payroll_employee(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $owner->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'owner-not-employee-dealer',
            'business_name' => 'Owner Not Employee Motors',
        ]);

        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $dept = Department::query()->where('dealer_id', $dealer->id)->firstOrFail();

        Sanctum::actingAs($owner);

        $this->postJson('/api/v1/admin/hr/employees', [
            'user_id' => $owner->id,
            'department_id' => $dept->id,
            'designation' => 'Owner',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['user_id']);
    }

    public function test_default_warehouse_attaches_primary_branch_when_present(): void
    {
        $owner = User::factory()->create(['status' => 'active']);
        $dealer = Dealer::query()->create([
            'owner_user_id' => $owner->id,
            'slug' => 'branch-warehouse-dealer',
            'business_name' => 'Branch Warehouse Dealer',
        ]);

        $branch = DealerBranch::query()->create([
            'dealer_id' => $dealer->id,
            'name' => 'HQ',
            'is_primary' => true,
        ]);

        DealerWorkspaceBootstrap::ensureInitialized($dealer);

        $warehouse = Warehouse::query()->where('dealer_id', $dealer->id)->firstOrFail();
        $this->assertSame((int) $branch->id, (int) $warehouse->branch_id);
    }
}
