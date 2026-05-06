<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Dealer;
use App\Models\Listing;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reportable_type' => ['required', Rule::in(['listing', 'dealer', 'user'])],
            'reportable_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:64'],
            'details' => ['nullable', 'string', 'max:5000'],
        ]);

        match ($data['reportable_type']) {
            'listing' => Listing::findOrFail($data['reportable_id']),
            'dealer' => Dealer::findOrFail($data['reportable_id']),
            'user' => User::findOrFail($data['reportable_id']),
            default => abort(422),
        };

        $report = Report::create([
            'reporter_user_id' => $request->user()->id,
            'reportable_type' => $data['reportable_type'],
            'reportable_id' => $data['reportable_id'],
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'status' => 'pending',
        ]);

        return response()->json(['message' => 'Report submitted.', 'data' => ['id' => $report->id]], 201);
    }
}
