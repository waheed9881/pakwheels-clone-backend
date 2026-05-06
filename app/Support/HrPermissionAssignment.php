<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

final class HrPermissionAssignment
{
    /** @var list<string> */
    private const HR_MANAGER_ASSIGNABLE = [
        'admin.dashboard.view',
        'hr.suite.access',
        'marketplace.participate.buyer',
        'marketplace.participate.seller',
    ];

    /** @var list<string> */
    private const DEALER_ASSIGNABLE = [
        'dealer.workspace.access',
        'hr.suite.access',
        'finance.suite.access',
        'marketplace.participate.buyer',
        'marketplace.participate.seller',
    ];

    /** @return list<string> */
    public static function assignablePermissionNames(?User $actor): array
    {
        if ($actor === null) {
            return [];
        }

        if ($actor->hasRole('super_admin') || $actor->hasRole('admin')) {
            return Permission::query()
                ->where('guard_name', AppPermissions::GUARD)
                ->orderBy('name')
                ->pluck('name')
                ->all();
        }

        if ($actor->hasRole('hr_manager')) {
            return array_values(array_intersect(self::HR_MANAGER_ASSIGNABLE, AppPermissions::NAMES));
        }

        if ($actor->hasRole(['dealer', 'employee'])) {
            return array_values(array_intersect(self::DEALER_ASSIGNABLE, AppPermissions::NAMES));
        }

        return [];
    }

    /** @param  list<string>  $incomingAssignableSubset */
    public static function assertAssignable(User $actor, array $incomingAssignableSubset): void
    {
        $allowed = self::assignablePermissionNames($actor);
        $bad = array_values(array_diff($incomingAssignableSubset, $allowed));
        if ($bad !== []) {
            throw ValidationException::withMessages([
                'permissions' => ['These permissions cannot be assigned with your account: '.implode(', ', $bad).'.'],
            ]);
        }
    }

    /**
     * Preserve permissions the actor cannot assign (e.g. admin.listings.moderate) and merge with incoming picks.
     *
     * @param  list<string>  $incomingAssignableSubset
     * @return list<string>
     */
    public static function mergedPermissionNames(User $actor, User $subject, array $incomingAssignableSubset): array
    {
        self::assertAssignable($actor, $incomingAssignableSubset);

        $assignable = self::assignablePermissionNames($actor);
        $existing = $subject->permissions()->pluck('name')->all();
        $preserved = array_values(array_diff($existing, $assignable));

        return array_values(array_unique([...$preserved, ...$incomingAssignableSubset]));
    }
}
