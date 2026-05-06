<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\AppPermissions;
use App\Support\HrPermissionAssignment;
use App\Support\HrRoleAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

class AdminHrAccessController extends Controller
{
    public function roles(Request $request): JsonResponse
    {
        $names = HrRoleAssignment::assignableRoleNames($request->user());

        return response()->json([
            'data' => array_map(static fn (string $name) => ['name' => $name], $names),
        ]);
    }

    public function permissions(Request $request): JsonResponse
    {
        $rows = Permission::query()
            ->where('guard_name', AppPermissions::GUARD)
            ->orderBy('name')
            ->get(['name']);

        return response()->json([
            'data' => $rows,
        ]);
    }

    public function assignablePermissions(Request $request): JsonResponse
    {
        $names = HrPermissionAssignment::assignablePermissionNames($request->user());

        return response()->json([
            'data' => array_map(static fn (string $name) => ['name' => $name], $names),
        ]);
    }
}
