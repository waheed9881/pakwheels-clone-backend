<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminHrDepartmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Department::query()->orderBy('name');
        FinanceHrTenant::scopeDepartments($query, $request->user());

        if (
            $request->boolean('platform_only')
            && FinanceHrTenant::mode($request->user()) === FinanceHrTenant::MODE_ALL
        ) {
            $query->whereNull('dealer_id');
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 50)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => FinanceHrTenant::uniqueNameForDepartment($request->user()),
        ]);

        $dealerId = FinanceHrTenant::dealerIdForWrites($request->user());

        $dept = Department::query()->create([
            'name' => $data['name'],
            'dealer_id' => $dealerId,
        ]);

        return response()->json(['message' => 'Department created.', 'data' => $dept], 201);
    }

    public function update(Request $request, Department $department): JsonResponse
    {
        $data = $request->validate([
            'name' => FinanceHrTenant::uniqueNameForDepartment($request->user(), $department->id),
        ]);

        $department->update($data);

        return response()->json(['message' => 'Department updated.', 'data' => $department->fresh()]);
    }

    public function destroy(Department $department): JsonResponse
    {
        $department->delete();

        return response()->json(['message' => 'Department deleted.']);
    }
}
