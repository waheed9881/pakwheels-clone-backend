<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class HrRoleAssignment
{
    public const GUARD = 'web';

    /** @return list<string> */
    public static function assignableRoleNames(?User $actor): array
    {
        if ($actor === null) {
            return [];
        }

        if ($actor->hasRole('super_admin')) {
            return Role::query()->where('guard_name', self::GUARD)->orderBy('name')->pluck('name')->all();
        }

        if ($actor->hasRole('admin')) {
            return Role::query()->where('guard_name', self::GUARD)->where('name', '!=', 'super_admin')->orderBy('name')->pluck('name')->all();
        }

        if ($actor->hasRole('hr_manager')) {
            return ['account_manager', 'buyer', 'finance_officer', 'hr_manager', 'moderator', 'seller'];
        }

        if ($actor->hasRole(['dealer', 'employee'])) {
            return ['buyer', 'seller'];
        }

        return [];
    }

    /** @param  list<string>  $roles */
    public static function assertAssignable(User $actor, array $roles): void
    {
        $allowed = self::assignableRoleNames($actor);
        $bad = array_values(array_diff($roles, $allowed));
        if ($bad !== []) {
            throw ValidationException::withMessages([
                'roles' => ['These roles cannot be assigned with your account: '.implode(', ', $bad).'.'],
            ]);
        }
    }

    /**
     * Preserve roles the actor cannot assign (e.g. super_admin) and merge with incoming assignable picks.
     *
     * @param  list<string>  $incomingAssignableSubset
     * @return list<string>
     */
    public static function mergedRoleNames(User $actor, User $subject, array $incomingAssignableSubset): array
    {
        self::assertAssignable($actor, $incomingAssignableSubset);

        $assignable = self::assignableRoleNames($actor);
        $existing = $subject->roles()->pluck('name')->all();
        $preserved = array_values(array_diff($existing, $assignable));

        return array_values(array_unique([...$preserved, ...$incomingAssignableSubset]));
    }
}
