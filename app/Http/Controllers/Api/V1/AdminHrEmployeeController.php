<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Support\FinanceHrTenant;
use App\Support\HrEmployeeProvisioner;
use App\Support\HrPermissionAssignment;
use App\Support\HrRoleAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminHrEmployeeController extends Controller
{
    /** @return array<string, mixed> */
    private static function employeeRelations(): array
    {
        return [
            'department:id,name',
            'dealerBranch:id,name',
            'user' => static fn ($q) => $q->select('id', 'name', 'email')->with([
                'roles' => static fn ($r) => $r->select('id', 'name'),
                'permissions' => static fn ($p) => $p->select('id', 'name'),
            ]),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $query = Employee::query()
            ->with(self::employeeRelations())
            ->latest();

        FinanceHrTenant::scopeEmployees($query, $request->user());

        // Admin / super_admin: employee directory is platform HQ staff only (not showroom/dealer workforce).
        if (FinanceHrTenant::mode($request->user()) === FinanceHrTenant::MODE_ALL) {
            $query->whereNull('dealer_id');
        }

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->query('department_id'));
        }

        if ($request->filled('dealer_branch_id')) {
            $query->where('dealer_branch_id', (int) $request->query('dealer_branch_id'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 25)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();

        if (FinanceHrTenant::mode($actor) === FinanceHrTenant::MODE_DEALER && ! $request->filled('user_id')) {
            $data = $request->validate(HrEmployeeProvisioner::dealerNewAccountRules($actor));
            $employee = HrEmployeeProvisioner::createEmploymentWithNewUser(
                $actor,
                trim((string) $data['name']),
                strtolower(trim((string) $data['email'])),
                $data['password'],
                HrEmployeeProvisioner::employmentPayloadOnly($data),
            );
        } else {
            $data = $request->validate(HrEmployeeProvisioner::validationRules($actor));
            $employee = HrEmployeeProvisioner::createEmployment($actor, $data);
        }

        return response()->json([
            'message' => 'Employee record created.',
            'data' => $employee->fresh(self::employeeRelations()),
        ], 201);
    }

    public function syncRoles(Request $request, Employee $employee): JsonResponse
    {
        $actor = $request->user();
        $employee = FinanceHrTenant::resolveEmployee($actor, $employee->getKey());

        $data = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*' => ['string', 'max:64'],
        ]);

        $incoming = array_values(array_unique($data['roles']));

        $subject = $employee->user;

        $merged = HrRoleAssignment::mergedRoleNames($actor, $subject, $incoming);

        if ($merged === []) {
            throw ValidationException::withMessages([
                'roles' => ['At least one role must remain on the user.'],
            ]);
        }

        if ($subject->getKey() === $actor->getKey() && $actor->hasRole('super_admin')) {
            if (! in_array('super_admin', $merged, true)) {
                throw ValidationException::withMessages([
                    'roles' => ['You cannot remove super_admin from your own account.'],
                ]);
            }
        }

        $subject->syncRoles($merged);

        return response()->json([
            'message' => 'Roles updated.',
            'data' => $employee->fresh(self::employeeRelations()),
        ]);
    }

    public function syncPermissions(Request $request, Employee $employee): JsonResponse
    {
        $actor = $request->user();
        $employee = FinanceHrTenant::resolveEmployee($actor, $employee->getKey());

        $data = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'max:128'],
        ]);

        $incoming = array_values(array_unique($data['permissions']));

        $subject = $employee->user;

        $merged = HrPermissionAssignment::mergedPermissionNames($actor, $subject, $incoming);

        $subject->syncPermissions($merged);

        return response()->json([
            'message' => 'Direct permissions updated.',
            'data' => $employee->fresh(self::employeeRelations()),
        ]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $user = $request->user();
        $employee = FinanceHrTenant::resolveEmployee($user, $employee->getKey());

        $data = $request->validate([
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(function ($q) use ($user) {
                    FinanceHrTenant::scopeDepartments($q, $user);
                }),
            ],
            'dealer_branch_id' => ['nullable', 'integer', 'exists:dealer_branches,id'],
            'designation' => ['nullable', 'string', 'max:255'],
            'hired_at' => ['nullable', 'date'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (FinanceHrTenant::mode($user) === FinanceHrTenant::MODE_ALL && array_key_exists('department_id', $data) && $data['department_id'] !== null) {
            $deptDealerId = Department::query()->whereKey((int) $data['department_id'])->value('dealer_id');
            if ($deptDealerId !== null) {
                throw ValidationException::withMessages([
                    'department_id' => ['Use a platform department (or leave blank). Dealer showroom staff are managed from the dealer HR portal.'],
                ]);
            }
        }

        if (FinanceHrTenant::mode($user) === FinanceHrTenant::MODE_DEALER && array_key_exists('department_id', $data) && $data['department_id'] === null) {
            throw ValidationException::withMessages([
                'department_id' => ['Department cannot be cleared for dealer employees.'],
            ]);
        }

        $nextDealerId = $employee->dealer_id;
        if (array_key_exists('department_id', $data)) {
            $nextDealerId = $data['department_id'] !== null
                ? Department::query()->whereKey((int) $data['department_id'])->value('dealer_id')
                : null;
        }

        $nextBranchId = array_key_exists('dealer_branch_id', $data)
            ? $data['dealer_branch_id']
            : $employee->dealer_branch_id;

        FinanceHrTenant::assertDealerBranchForRow(
            $nextBranchId !== null ? (int) $nextBranchId : null,
            $nextDealerId !== null ? (int) $nextDealerId : null
        );

        if (array_key_exists('department_id', $data)) {
            if ($data['department_id'] !== null) {
                $data['dealer_id'] = $nextDealerId;
            } else {
                $data['dealer_id'] = null;
            }
        }

        $employee->update($data);

        return response()->json([
            'message' => 'Employee updated.',
            'data' => $employee->fresh(self::employeeRelations()),
        ]);
    }

    public function destroy(Request $request, Employee $employee): JsonResponse
    {
        $employee = FinanceHrTenant::resolveEmployee($request->user(), $employee->getKey());
        $employee->delete();

        return response()->json(['message' => 'Employee record deleted.']);
    }
}
