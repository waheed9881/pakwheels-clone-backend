<?php

namespace App\Support;

use App\Models\AttendanceLog;
use App\Models\ChartOfAccount;
use App\Models\Dealer;
use App\Models\DealerBranch;
use App\Models\DealerStaff;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\FinanceRecord;
use App\Models\JournalEntry;
use App\Models\LeaveRequest;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FinanceHrTenant
{
    public const MODE_ALL = 'all';

    public const MODE_PLATFORM = 'platform';

    public const MODE_DEALER = 'dealer';

    public static function mode(?User $user): string
    {
        if (! $user) {
            return self::MODE_ALL;
        }

        if ($user->hasRole(['super_admin', 'admin'])) {
            return self::MODE_ALL;
        }

        if ($user->hasRole(['dealer', 'employee'])) {
            return self::MODE_DEALER;
        }

        return self::MODE_PLATFORM;
    }

    public static function dealerIdForUser(?User $user): ?int
    {
        if (! $user || self::mode($user) !== self::MODE_DEALER) {
            return null;
        }

        $owned = Dealer::query()->where('owner_user_id', $user->id)->first();
        if ($owned !== null) {
            return (int) $owned->id;
        }

        $staffDealerId = DealerStaff::query()->where('user_id', $user->id)->value('dealer_id');
        if ($staffDealerId !== null) {
            return (int) $staffDealerId;
        }

        $payrollDealerId = Employee::query()
            ->where('user_id', $user->id)
            ->whereNotNull('dealer_id')
            ->value('dealer_id');

        return $payrollDealerId !== null ? (int) $payrollDealerId : null;
    }

    public static function dealerIdOrAbort(?User $user): int
    {
        $id = self::dealerIdForUser($user);
        if ($id === null) {
            abort(403, 'Create or join a dealer profile to use HR and finance.');
        }

        return $id;
    }

    /**
     * Accepts Eloquent or base query builders (e.g. Laravel's `exists` rule passes QueryBuilder).
     *
     * @param  EloquentBuilder<Model>|QueryBuilder  $query
     */
    public static function scopeDepartments(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    public static function scopeEmployees(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    public static function scopeChartAccounts(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    public static function scopeJournalEntries(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    public static function scopeExpenses(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    public static function scopeFinanceRecords(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    /** @param  EloquentBuilder<Model>|QueryBuilder  $query */
    public static function scopePayrollRuns(EloquentBuilder|QueryBuilder $query, ?User $user): void
    {
        match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => $query->whereNull('dealer_id'),
            self::MODE_DEALER => $query->where('dealer_id', self::dealerIdOrAbort($user)),
        };
    }

    public static function resolveDepartment(User $user, int|string $id): Department
    {
        $query = Department::query()->whereKey($id);
        self::scopeDepartments($query, $user);

        return $query->firstOrFail();
    }

    public static function resolveEmployee(User $user, int|string $id): Employee
    {
        $query = Employee::query()->whereKey($id);
        self::scopeEmployees($query, $user);

        return $query->firstOrFail();
    }

    public static function resolveChartOfAccount(User $user, int|string $id): ChartOfAccount
    {
        $query = ChartOfAccount::query()->whereKey($id);
        self::scopeChartAccounts($query, $user);

        return $query->firstOrFail();
    }

    public static function resolveJournalEntry(User $user, int|string $id): JournalEntry
    {
        $query = JournalEntry::query()->whereKey($id);
        self::scopeJournalEntries($query, $user);

        return $query->firstOrFail();
    }

    public static function resolveExpense(User $user, int|string $id): Expense
    {
        $query = Expense::query()->whereKey($id);
        self::scopeExpenses($query, $user);

        return $query->firstOrFail();
    }

    public static function resolveFinanceRecord(User $user, int|string $id): FinanceRecord
    {
        $query = FinanceRecord::query()->whereKey($id);
        self::scopeFinanceRecords($query, $user);

        return $query->firstOrFail();
    }

    public static function resolvePayrollRun(User $user, int|string $id): PayrollRun
    {
        $query = PayrollRun::query()->whereKey($id);
        self::scopePayrollRuns($query, $user);

        return $query->firstOrFail();
    }

    public static function resolveAttendanceLog(User $user, int|string $id): AttendanceLog
    {
        $log = AttendanceLog::query()->whereKey($id)->firstOrFail();
        self::resolveEmployee($user, $log->employee_id);

        return $log;
    }

    public static function resolveLeaveRequest(User $user, int|string $id): LeaveRequest
    {
        $leave = LeaveRequest::query()->whereKey($id)->firstOrFail();
        self::resolveEmployee($user, $leave->employee_id);

        return $leave;
    }

    public static function dealerIdForWrites(?User $user): ?int
    {
        return match (self::mode($user)) {
            self::MODE_ALL => null,
            self::MODE_PLATFORM => null,
            self::MODE_DEALER => self::dealerIdOrAbort($user),
        };
    }

    /**
     * Department names are unique per tenant (null dealer_id = platform).
     *
     * @return array<int, mixed>
     */
    public static function uniqueNameForDepartment(?User $user, ?int $exceptDepartmentId = null): array
    {
        $did = self::dealerIdForWrites($user);

        $rule = Rule::unique('departments', 'name')->where(
            fn ($q) => $did === null ? $q->whereNull('dealer_id') : $q->where('dealer_id', $did)
        );

        if ($exceptDepartmentId !== null) {
            $rule = $rule->ignore($exceptDepartmentId);
        }

        return ['required', 'string', 'max:255', $rule];
    }

    public static function chartAccountVisibleToUser(ChartOfAccount $account, User $user): bool
    {
        return match (self::mode($user)) {
            self::MODE_ALL => true,
            self::MODE_PLATFORM => $account->dealer_id === null,
            self::MODE_DEALER => $account->dealer_id !== null && (int) $account->dealer_id === self::dealerIdOrAbort($user),
        };
    }

    /**
     * @param  array<int, int>  $chartOfAccountIds
     */
    public static function assertChartAccountsInTenant(User $user, array $chartOfAccountIds): void
    {
        $uniqueIds = array_values(array_unique($chartOfAccountIds));
        $accounts = ChartOfAccount::query()->whereIn('id', $uniqueIds)->get()->keyBy('id');

        foreach ($uniqueIds as $id) {
            $account = $accounts->get($id);
            if ($account === null || ! self::chartAccountVisibleToUser($account, $user)) {
                throw ValidationException::withMessages([
                    'lines' => ['One or more chart accounts are not available in your workspace.'],
                ]);
            }
        }
    }

    /** Showroom branch must belong to the same dealer as the HR/finance row (or be omitted). */
    public static function assertDealerBranchForRow(?int $branchId, ?int $rowDealerId): void
    {
        if ($branchId === null) {
            return;
        }

        $branch = DealerBranch::query()->find($branchId);
        if ($branch === null) {
            throw ValidationException::withMessages([
                'dealer_branch_id' => ['Invalid branch.'],
            ]);
        }

        if ($rowDealerId === null) {
            throw ValidationException::withMessages([
                'dealer_branch_id' => ['Branch is only allowed on dealer-scoped records.'],
            ]);
        }

        if ((int) $branch->dealer_id !== (int) $rowDealerId) {
            throw ValidationException::withMessages([
                'dealer_branch_id' => ['Branch does not belong to this dealer.'],
            ]);
        }
    }
}
