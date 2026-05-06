<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Department;
use App\Models\User;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HireFromInterviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_hire_from_platform_interview(): void
    {
        $admin = User::factory()->create(['status' => 'active']);
        $admin->assignRole('super_admin');

        $newUser = User::factory()->create(['status' => 'active']);

        $dept = Department::query()->whereNull('dealer_id')->firstOrFail();

        $interviewId = DB::table('interview_schedules')->insertGetId([
            'dealer_id' => null,
            'recruitment_opening_id' => null,
            'candidate_name' => 'Test Candidate',
            'candidate_email' => 'cand@test.test',
            'scheduled_at' => now(),
            'status' => 'completed',
            'outcome' => 'selected',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        $response = $this->postJson("/api/v1/admin/hr/interview-schedules/{$interviewId}/hire", [
            'user_id' => $newUser->id,
            'department_id' => $dept->id,
            'designation' => 'Engineer',
            'base_salary' => 50000,
        ]);

        $response->assertCreated();
        $this->assertIsInt($response->json('data.employee_id'));
        $this->assertGreaterThan(0, $response->json('data.employee_id'));
    }

    public function test_dealer_can_hire_from_dealer_interview(): void
    {
        $dealerUser = User::factory()->create(['status' => 'active']);
        $dealerUser->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $dealerUser->id,
            'slug' => 'hire-test-dealer',
            'business_name' => 'Hire Test Dealer',
        ]);

        $dept = Department::query()->create([
            'name' => 'Sales Floor',
            'dealer_id' => $dealer->id,
        ]);

        $newUser = User::factory()->create(['status' => 'active']);

        $interviewId = DB::table('interview_schedules')->insertGetId([
            'dealer_id' => $dealer->id,
            'recruitment_opening_id' => null,
            'candidate_name' => 'Showroom Candidate',
            'candidate_email' => 'show@test.test',
            'scheduled_at' => now(),
            'status' => 'completed',
            'outcome' => 'selected',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($dealerUser);

        $response = $this->postJson("/api/v1/admin/hr/interview-schedules/{$interviewId}/hire", [
            'user_id' => $newUser->id,
            'department_id' => $dept->id,
            'designation' => 'Sales',
        ]);

        $response->assertCreated();
    }

    public function test_dealer_can_hire_from_interview_with_password_without_existing_user(): void
    {
        $this->seed(PermissionCatalogSeeder::class);

        $dealerUser = User::factory()->create(['status' => 'active']);
        $dealerUser->assignRole('dealer');

        $dealer = Dealer::query()->create([
            'owner_user_id' => $dealerUser->id,
            'slug' => 'hire-provision-dealer',
            'business_name' => 'Hire Provision Dealer',
        ]);

        $dept = Department::query()->create([
            'name' => 'Floor',
            'dealer_id' => $dealer->id,
        ]);

        $interviewId = DB::table('interview_schedules')->insertGetId([
            'dealer_id' => $dealer->id,
            'recruitment_opening_id' => null,
            'candidate_name' => 'Walk-in Hire',
            'candidate_email' => 'walkin-hire@test.local',
            'scheduled_at' => now(),
            'status' => 'completed',
            'outcome' => 'selected',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($dealerUser);

        $hire = $this->postJson("/api/v1/admin/hr/interview-schedules/{$interviewId}/hire", [
            'password' => 'WalkInHire1!xx',
            'password_confirmation' => 'WalkInHire1!xx',
            'department_id' => $dept->id,
            'designation' => 'Greeter',
        ]);

        $hire->assertCreated();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'walkin-hire@test.local',
            'password' => 'WalkInHire1!xx',
        ]);

        $login->assertOk();
        $this->assertNotEmpty($login->json('token'));
    }
}
