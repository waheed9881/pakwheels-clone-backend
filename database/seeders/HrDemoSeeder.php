<?php

namespace Database\Seeders;

use App\Models\AttendanceLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

class HrDemoSeeder extends Seeder
{
    private function ensureDemoStaffUsers(): void
    {
        if (! Role::query()->where('name', 'hr_manager')->exists()) {
            $this->call(RoleSeeder::class);
        }

        $hr = User::query()->updateOrCreate(
            ['email' => 'hr.manager@banglarchaka.test'],
            [
                'name' => 'HR Manager Demo',
                'phone' => '+8801700000101',
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
            ]
        );
        $hr->syncRoles(['hr_manager']);

        $finance = User::query()->updateOrCreate(
            ['email' => 'finance.officer@banglarchaka.test'],
            [
                'name' => 'Finance Officer Demo',
                'phone' => '+8801700000102',
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
            ]
        );
        $finance->syncRoles(['finance_officer']);

        $account = User::query()->updateOrCreate(
            ['email' => 'account.manager@banglarchaka.test'],
            [
                'name' => 'Account Manager Demo',
                'phone' => '+8801700000103',
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
            ]
        );
        $account->syncRoles(['account_manager']);
    }

    public function run(): void
    {
        $this->ensureDemoStaffUsers();

        $ops = Department::query()->updateOrCreate(
            ['name' => 'Operations', 'dealer_id' => null],
            ['name' => 'Operations', 'dealer_id' => null]
        );
        $support = Department::query()->updateOrCreate(
            ['name' => 'Customer Support', 'dealer_id' => null],
            ['name' => 'Customer Support', 'dealer_id' => null]
        );
        $finance = Department::query()->updateOrCreate(
            ['name' => 'Finance', 'dealer_id' => null],
            ['name' => 'Finance', 'dealer_id' => null]
        );

        $staffSeed = [
            ['email' => 'buyer1@banglarchaka.test', 'department_id' => $ops->id, 'designation' => 'Operations Associate', 'salary' => 42000],
            ['email' => 'buyer2@banglarchaka.test', 'department_id' => $support->id, 'designation' => 'Support Specialist', 'salary' => 38000],
            ['email' => 'buyer3@banglarchaka.test', 'department_id' => $finance->id, 'designation' => 'Finance Analyst', 'salary' => 52000],
        ];

        foreach ($staffSeed as $row) {
            $user = User::query()->where('email', $row['email'])->first();
            if (! $user) {
                continue;
            }

            $employee = Employee::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'department_id' => $row['department_id'],
                    'designation' => $row['designation'],
                    'hired_at' => now()->subMonths(6),
                    'base_salary' => $row['salary'],
                    'dealer_id' => null,
                ]
            );

            if (! AttendanceLog::query()->where('employee_id', $employee->id)->exists()) {
                AttendanceLog::query()->create([
                    'employee_id' => $employee->id,
                    'clock_in' => now()->subDays(2)->setTime(9, 15),
                    'clock_out' => now()->subDays(2)->setTime(17, 45),
                ]);
            }

            if (! LeaveRequest::query()->where('employee_id', $employee->id)->exists()) {
                LeaveRequest::query()->create([
                    'employee_id' => $employee->id,
                    'start_date' => now()->addDays(10)->toDateString(),
                    'end_date' => now()->addDays(11)->toDateString(),
                    'leave_type' => 'annual',
                    'status' => 'pending',
                ]);
            }
        }

        PayrollRun::query()->firstOrCreate(
            ['period' => now()->format('Y-m'), 'dealer_id' => null],
            [
                'pay_date' => now()->addDays(5)->toDateString(),
                'status' => 'draft',
            ]
        );

        $dealerUser = User::query()->where('email', 'dealer@banglarchaka.test')->first();
        $dealerId = $dealerUser?->ownedDealers()->value('id');
        if (! $dealerId) {
            return;
        }

        $dealerOps = Department::query()->updateOrCreate(
            ['name' => 'Showroom Operations', 'dealer_id' => $dealerId],
            ['name' => 'Showroom Operations', 'dealer_id' => $dealerId]
        );
        $dealerSales = Department::query()->updateOrCreate(
            ['name' => 'Retail Sales', 'dealer_id' => $dealerId],
            ['name' => 'Retail Sales', 'dealer_id' => $dealerId]
        );

        $dealerEmpAUser = User::query()->updateOrCreate(
            ['email' => 'dealer.emp1@banglarchaka.test'],
            ['name' => 'Dealer Employee One', 'phone' => '+8801700000201', 'password' => 'password', 'status' => 'active']
        );
        $dealerEmpBUser = User::query()->updateOrCreate(
            ['email' => 'dealer.emp2@banglarchaka.test'],
            ['name' => 'Dealer Employee Two', 'phone' => '+8801700000202', 'password' => 'password', 'status' => 'active']
        );

        $dealerEmpA = Employee::query()->updateOrCreate(
            ['user_id' => $dealerEmpAUser->id],
            ['department_id' => $dealerOps->id, 'designation' => 'Floor Supervisor', 'hired_at' => now()->subMonths(9), 'base_salary' => 46000, 'dealer_id' => $dealerId]
        );
        $dealerEmpB = Employee::query()->updateOrCreate(
            ['user_id' => $dealerEmpBUser->id],
            ['department_id' => $dealerSales->id, 'designation' => 'Sales Consultant', 'hired_at' => now()->subMonths(4), 'base_salary' => 39000, 'dealer_id' => $dealerId]
        );

        AttendanceLog::query()->updateOrCreate(
            ['employee_id' => $dealerEmpA->id, 'clock_in' => now()->subDay()->setTime(9, 5)],
            ['clock_out' => now()->subDay()->setTime(18, 0)]
        );
        AttendanceLog::query()->updateOrCreate(
            ['employee_id' => $dealerEmpB->id, 'clock_in' => now()->setTime(10, 0)],
            ['clock_out' => null]
        );

        LeaveRequest::query()->updateOrCreate(
            ['employee_id' => $dealerEmpA->id, 'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(4)->toDateString()],
            ['leave_type' => 'casual', 'status' => 'pending']
        );
        LeaveRequest::query()->updateOrCreate(
            ['employee_id' => $dealerEmpB->id, 'start_date' => now()->subDays(7)->toDateString(), 'end_date' => now()->subDays(6)->toDateString()],
            ['leave_type' => 'sick', 'status' => 'approved', 'approved_by_user_id' => $dealerUser->id]
        );

        $dealerRun = PayrollRun::query()->firstOrCreate(
            ['period' => now()->format('Y-m'), 'dealer_id' => $dealerId],
            ['pay_date' => now()->addDays(5)->toDateString(), 'status' => 'draft']
        );
        DB::table('payslips')->updateOrInsert(
            ['payroll_run_id' => $dealerRun->id, 'employee_id' => $dealerEmpA->id],
            ['gross' => 46000, 'deductions' => 2000, 'net' => 44000, 'updated_at' => now(), 'created_at' => now()]
        );
        DB::table('payslips')->updateOrInsert(
            ['payroll_run_id' => $dealerRun->id, 'employee_id' => $dealerEmpB->id],
            ['gross' => 39000, 'deductions' => 1500, 'net' => 37500, 'updated_at' => now(), 'created_at' => now()]
        );

        if (! Schema::hasTable('designations')) {
            return;
        }

        $salesDesignationId = DB::table('designations')->where(['dealer_id' => $dealerId, 'name' => 'Sales Executive'])->value('id');
        if (! $salesDesignationId) {
            $salesDesignationId = DB::table('designations')->insertGetId([
                'dealer_id' => $dealerId,
                'name' => 'Sales Executive',
                'description' => 'Handles walk-in and online leads.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('salary_advances')->updateOrInsert(
            ['dealer_id' => $dealerId, 'employee_id' => $dealerEmpB->id, 'requested_on' => now()->subDays(2)->toDateString()],
            ['amount' => 8000, 'status' => 'pending', 'notes' => 'Medical emergency', 'updated_at' => now(), 'created_at' => now()]
        );

        DB::table('hr_announcements')->updateOrInsert(
            ['dealer_id' => $dealerId, 'title' => 'Monthly townhall'],
            ['body' => 'Townhall on Friday 4pm. Attendance is mandatory for all teams.', 'published_at' => now()->subDay(), 'updated_at' => now(), 'created_at' => now()]
        );

        $openingId = DB::table('recruitment_openings')->where(['dealer_id' => $dealerId, 'title' => 'Senior Sales Executive'])->value('id');
        if (! $openingId) {
            $openingId = DB::table('recruitment_openings')->insertGetId([
                'dealer_id' => $dealerId,
                'department_id' => $dealerSales->id,
                'designation_id' => $salesDesignationId,
                'title' => 'Senior Sales Executive',
                'description' => 'Lead showroom sales targets and digital responses.',
                'status' => 'open',
                'deadline' => now()->addDays(20)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('interview_schedules')->updateOrInsert(
            ['dealer_id' => $dealerId, 'candidate_name' => 'Nusrat Jahan', 'scheduled_at' => now()->addDays(2)->setTime(11, 30)],
            ['recruitment_opening_id' => $openingId, 'candidate_email' => 'nusrat.candidate@example.com', 'status' => 'scheduled', 'notes' => 'Round 1 - HR + Sales Lead', 'updated_at' => now(), 'created_at' => now()]
        );

        DB::table('employee_lifecycle_events')->updateOrInsert(
            ['dealer_id' => $dealerId, 'employee_id' => $dealerEmpA->id, 'event_type' => 'onboarding', 'event_date' => now()->subMonths(9)->toDateString()],
            ['notes' => 'Completed onboarding checklist.', 'updated_at' => now(), 'created_at' => now()]
        );
        DB::table('employee_lifecycle_events')->updateOrInsert(
            ['dealer_id' => $dealerId, 'employee_id' => $dealerEmpB->id, 'event_type' => 'offboarding', 'event_date' => now()->addMonths(1)->toDateString()],
            ['notes' => 'Planned transfer to another branch.', 'updated_at' => now(), 'created_at' => now()]
        );

        DB::table('performance_reviews')->updateOrInsert(
            ['dealer_id' => $dealerId, 'employee_id' => $dealerEmpA->id, 'review_date' => now()->subMonth()->toDateString()],
            ['rating' => 4.40, 'summary' => 'Consistent floor discipline and customer handling.', 'goals' => 'Reduce lead response time under 5 mins.', 'updated_at' => now(), 'created_at' => now()]
        );

        DB::table('training_records')->updateOrInsert(
            ['dealer_id' => $dealerId, 'employee_id' => $dealerEmpB->id, 'title' => 'CRM Lead Follow-up Workshop'],
            ['completed_on' => now()->subDays(12)->toDateString(), 'provider' => 'Internal L&D', 'notes' => 'Passed assessment with 88%.', 'updated_at' => now(), 'created_at' => now()]
        );

        DB::table('employee_benefits')->updateOrInsert(
            ['dealer_id' => $dealerId, 'employee_id' => $dealerEmpA->id, 'benefit_type' => 'Health Insurance'],
            ['amount' => 3500, 'effective_from' => now()->startOfMonth()->toDateString(), 'effective_to' => null, 'notes' => 'Family plan', 'updated_at' => now(), 'created_at' => now()]
        );
    }
}
