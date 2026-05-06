<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Support\FinanceHrTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminHrLeaveRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = LeaveRequest::query()
            ->with(['employee.user:id,name,email', 'approvedBy:id,name'])
            ->latest();

        $query->whereHas('employee', function ($q) use ($request): void {
            FinanceHrTenant::scopeEmployees($q, $request->user());
        });

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 25)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'employee_id' => [
                'required',
                'integer',
                Rule::exists('employees', 'id')->where(function ($q) use ($user) {
                    FinanceHrTenant::scopeEmployees($q, $user);
                }),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'leave_type' => ['required', 'string', 'max:32'],
        ]);

        $leave = LeaveRequest::query()->create([
            ...$data,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Leave request submitted.',
            'data' => $leave->fresh(['employee.user:id,name,email']),
        ], 201);
    }

    public function update(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'rejected'])],
        ]);

        $payload = [
            'status' => $data['status'],
            'approved_by_user_id' => $data['status'] === 'approved' ? $request->user()?->id : null,
        ];

        $leaveRequest->update($payload);

        return response()->json([
            'message' => 'Leave request updated.',
            'data' => $leaveRequest->fresh(['employee.user:id,name,email', 'approvedBy:id,name']),
        ]);
    }
}
