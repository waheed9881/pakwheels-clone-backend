<?php

namespace App\Support;

use App\Models\Dealer;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class HrEmployeeProvisioner
{
    /** Employment fields shared by legacy (existing user) and showroom provision flows. *
     * @return array<string, mixed>
     */
    public static function employmentFieldRules(User $actor): array
    {
        return [
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(function ($q) use ($actor) {
                    FinanceHrTenant::scopeDepartments($q, $actor);
                }),
            ],
            'dealer_branch_id' => ['nullable', 'integer', 'exists:dealer_branches,id'],
            'designation' => ['nullable', 'string', 'max:255'],
            'hired_at' => ['nullable', 'date'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['string', 'max:64'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'max:128'],
        ];
    }

    /** Full validation when attaching an existing user account (platform admin / legacy dealer path). *
     * @return array<string, mixed>
     */
    public static function validationRules(User $user): array
    {
        return array_merge([
            'user_id' => ['required', 'integer', 'exists:users,id', Rule::unique('employees', 'user_id')],
        ], self::employmentFieldRules($user));
    }

    /** Dealer showroom: create a net-new login alongside the payroll row. *
     * @return array<string, mixed>
     */
    public static function dealerNewAccountRules(User $actor): array
    {
        return array_merge([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], self::employmentFieldRules($actor));
    }

    /**
     * Strip credential / identity keys before passing into {@see createEmployment()}.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function employmentPayloadOnly(array $validated): array
    {
        unset($validated['name'], $validated['email'], $validated['password'], $validated['password_confirmation']);

        return $validated;
    }

    /**
     * Create an active user with the employee role, then the payroll row (validated employment payload without user_id).
     *
     * @param  array<string, mixed>  $employmentPayload  department_id, designation, … — never user_id
     */
    public static function createEmploymentWithNewUser(
        User $actor,
        string $name,
        string $email,
        #[\SensitiveParameter]
        string $password,
        array $employmentPayload,
    ): Employee {
        return DB::transaction(function () use ($actor, $name, $email, $password, $employmentPayload): Employee {
            Role::query()->firstOrCreate(
                ['name' => 'employee', 'guard_name' => 'web'],
            );

            $subject = User::query()->create([
                'name' => $name,
                'email' => strtolower(trim($email)),
                'password' => $password,
                'status' => 'active',
                'registration_type' => 'buyer',
                'email_verified_at' => now(),
            ]);

            $subject->syncRoles(['employee']);

            return self::createEmployment($actor, [
                ...$employmentPayload,
                'user_id' => $subject->id,
            ]);
        });
    }

    /**
     * Create employee row and optionally sync roles / direct permissions (validated payload).
     *
     * @param  array<string, mixed>  $data  validated keys including user_id, department_id, roles?, permissions?, …
     */
    public static function createEmployment(User $actor, array $data): Employee
    {
        $roleNames = array_values(array_unique($data['roles'] ?? []));
        unset($data['roles']);
        $permissionNames = array_values(array_unique($data['permissions'] ?? []));
        unset($data['permissions']);

        if (FinanceHrTenant::mode($actor) === FinanceHrTenant::MODE_ALL && ! empty($data['department_id'])) {
            $deptDealerId = Department::query()->whereKey((int) $data['department_id'])->value('dealer_id');
            if ($deptDealerId !== null) {
                throw ValidationException::withMessages([
                    'department_id' => ['Use a platform department (or leave blank). Dealer showroom staff are managed from the dealer HR portal.'],
                ]);
            }
        }

        if (FinanceHrTenant::mode($actor) === FinanceHrTenant::MODE_DEALER && empty($data['department_id'])) {
            throw ValidationException::withMessages([
                'department_id' => ['Department is required for dealer employees.'],
            ]);
        }

        $dealerId = null;
        if (! empty($data['department_id'])) {
            $dealerId = Department::query()->whereKey((int) $data['department_id'])->value('dealer_id');
        }

        if ($dealerId !== null) {
            $showroomOwnerId = Dealer::query()->whereKey((int) $dealerId)->value('owner_user_id');
            if ($showroomOwnerId !== null && (int) $showroomOwnerId === (int) $data['user_id']) {
                throw ValidationException::withMessages([
                    'user_id' => ['The showroom owner login is not a payroll employee. Add staff from dealer HR with a separate login.'],
                ]);
            }
        }

        FinanceHrTenant::assertDealerBranchForRow(
            isset($data['dealer_branch_id']) ? (int) $data['dealer_branch_id'] : null,
            $dealerId !== null ? (int) $dealerId : null
        );

        $employee = Employee::query()->create([
            ...$data,
            'dealer_id' => $dealerId,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);

        $subjectId = (int) $data['user_id'];

        if ($roleNames !== []) {
            $subject = User::query()->findOrFail($subjectId);
            $merged = HrRoleAssignment::mergedRoleNames($actor, $subject, $roleNames);
            if ($merged === []) {
                throw ValidationException::withMessages([
                    'roles' => ['At least one role must remain on the user.'],
                ]);
            }
            $subject->syncRoles($merged);
        }

        if ($permissionNames !== []) {
            $subject = User::query()->findOrFail($subjectId);
            $mergedPerms = HrPermissionAssignment::mergedPermissionNames($actor, $subject, $permissionNames);
            $subject->syncPermissions($mergedPerms);
        }

        return $employee;
    }
}
