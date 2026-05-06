<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\Dealer;
use App\Models\DealerBranch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

final class DealerWorkspaceBootstrap
{
    /** @var array<int, array{name: string, code: string, type: string}> */
    private const DEFAULT_ACCOUNTS = [
        ['name' => 'Cash & Bank', 'code' => '1000', 'type' => 'asset'],
        ['name' => 'Accounts Receivable', 'code' => '1200', 'type' => 'asset'],
        ['name' => 'Sales Revenue', 'code' => '4000', 'type' => 'revenue'],
        ['name' => 'Operating Expenses', 'code' => '5000', 'type' => 'expense'],
    ];

    private const DEFAULT_DEPARTMENTS = ['General', 'Sales', 'Service'];

    private const DEFAULT_WAREHOUSE_NAME = 'Main warehouse';

    public static function ensureInitialized(Dealer $dealer): void
    {
        DB::transaction(function () use ($dealer): void {
            self::seedDepartmentsIfEmpty($dealer);
            self::seedChartAccountsIfEmpty($dealer);
            self::seedDefaultWarehouseIfNone($dealer);
        });
    }

    public static function generalDepartment(Dealer $dealer): Department
    {
        return Department::query()
            ->where('dealer_id', $dealer->id)
            ->where('name', 'General')
            ->firstOrFail();
    }

    private static function seedDepartmentsIfEmpty(Dealer $dealer): void
    {
        $has = Department::query()->where('dealer_id', $dealer->id)->exists();
        if ($has) {
            return;
        }

        foreach (self::DEFAULT_DEPARTMENTS as $name) {
            Department::query()->create([
                'dealer_id' => $dealer->id,
                'name' => $name,
            ]);
        }
    }

    private static function seedChartAccountsIfEmpty(Dealer $dealer): void
    {
        $has = ChartOfAccount::query()->where('dealer_id', $dealer->id)->exists();
        if ($has) {
            return;
        }

        foreach (self::DEFAULT_ACCOUNTS as $row) {
            ChartOfAccount::query()->create([
                'dealer_id' => $dealer->id,
                'code' => $row['code'],
                'name' => $row['name'],
                'type' => $row['type'],
            ]);
        }
    }

    private static function seedDefaultWarehouseIfNone(Dealer $dealer): void
    {
        $has = Warehouse::query()->where('dealer_id', $dealer->id)->exists();
        if ($has) {
            return;
        }

        Warehouse::query()->create([
            'dealer_id' => $dealer->id,
            'branch_id' => self::defaultBranchIdForWarehouse($dealer),
            'name' => self::DEFAULT_WAREHOUSE_NAME,
        ]);
    }

    private static function defaultBranchIdForWarehouse(Dealer $dealer): ?int
    {
        $primary = DealerBranch::query()
            ->where('dealer_id', $dealer->id)
            ->where('is_primary', true)
            ->value('id');

        if ($primary !== null) {
            return (int) $primary;
        }

        $first = DealerBranch::query()
            ->where('dealer_id', $dealer->id)
            ->orderBy('id')
            ->value('id');

        return $first !== null ? (int) $first : null;
    }

    /**
     * Link showroom staff to HR employee under “General” + optional designation.
     */
    public static function syncStaffEmployee(Dealer $dealer, User $user, ?string $roleTitle): void
    {
        self::ensureInitialized($dealer);

        self::assertNoOtherDealerEmployment($user->id, $dealer->id);

        $general = self::generalDepartment($dealer);

        Employee::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'dealer_id' => $dealer->id,
                'department_id' => $general->id,
                'dealer_branch_id' => null,
                'designation' => $roleTitle ?: 'Staff',
                'hired_at' => now()->toDateString(),
            ]
        );
    }

    public static function removeStaffEmployee(Dealer $dealer, int $userId): void
    {
        if ($userId === $dealer->owner_user_id) {
            return;
        }

        Employee::query()
            ->where('dealer_id', $dealer->id)
            ->where('user_id', $userId)
            ->delete();
    }

    private static function assertNoOtherDealerEmployment(int $userId, int $dealerId): void
    {
        $conflict = Employee::query()
            ->where('user_id', $userId)
            ->whereNotNull('dealer_id')
            ->where('dealer_id', '!=', $dealerId)
            ->exists();

        abort_if($conflict, 422, 'This user is already on HR payroll at another dealership.');
    }
}
