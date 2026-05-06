<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Report;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Report::query()->with(['reporter:id,name,email'])->latest();

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('reportable_type')) {
            $query->where('reportable_type', (string) $request->query('reportable_type'));
        }

        return response()->json([
            'data' => $query->paginate((int) $request->query('per_page', 25)),
        ]);
    }

    public function update(Request $request, Report $report): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'in_review', 'resolved', 'rejected'])],
        ]);

        $report->update(['status' => $data['status']]);

        return response()->json(['message' => 'Report status updated.', 'data' => $report->fresh('reporter')]);
    }
}
