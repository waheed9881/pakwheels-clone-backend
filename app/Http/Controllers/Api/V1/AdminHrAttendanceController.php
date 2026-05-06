<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Support\FinanceHrTenant;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminHrAttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AttendanceLog::query()->with(['employee.user:id,name,email'])->latest('clock_in');

        $query->whereHas('employee', function ($q) use ($request): void {
            FinanceHrTenant::scopeEmployees($q, $request->user());
        });

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->query('employee_id'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 40)),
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
                    $q->where('is_active', true);
                }),
            ],
            'clock_in' => ['nullable', 'date'],
            'clock_out' => ['nullable', 'date', 'after_or_equal:clock_in'],
        ]);

        if (empty($data['clock_in']) && empty($data['clock_out'])) {
            $data['clock_in'] = now();
        }

        $log = AttendanceLog::query()->create([
            'employee_id' => $data['employee_id'],
            'clock_in' => isset($data['clock_in']) ? $data['clock_in'] : null,
            'clock_out' => $data['clock_out'] ?? null,
        ]);

        return response()->json([
            'message' => 'Attendance log saved.',
            'data' => $log->fresh(['employee.user:id,name,email']),
        ], 201);
    }

    public function update(Request $request, AttendanceLog $attendanceLog): JsonResponse
    {
        $data = $request->validate([
            'clock_out' => ['nullable', 'date'],
        ]);

        $clockOut = isset($data['clock_out']) ? Carbon::parse($data['clock_out']) : now();

        if ($attendanceLog->clock_in && $clockOut->lt($attendanceLog->clock_in)) {
            return response()->json(['message' => 'clock_out must be after clock_in.'], 422);
        }

        $attendanceLog->update(['clock_out' => $clockOut]);

        return response()->json([
            'message' => 'Attendance updated.',
            'data' => $attendanceLog->fresh(['employee.user:id,name,email']),
        ]);
    }
}
