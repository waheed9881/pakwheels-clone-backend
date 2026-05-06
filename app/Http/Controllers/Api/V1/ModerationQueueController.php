<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ModerationQueueItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModerationQueueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = ModerationQueueItem::query()->with(['queueable'])->latest();

        if ($request->filled('status')) {
            $status = (string) $request->query('status');
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        } else {
            $query->where('status', 'pending');
        }

        return response()->json(['data' => $query->paginate((int) $request->query('per_page', 25))]);
    }

    public function assign(Request $request, ModerationQueueItem $item): JsonResponse
    {
        $data = $request->validate([
            'assigned_to_user_id' => ['nullable', 'exists:users,id'],
        ]);

        $item->update(['assigned_to_user_id' => $data['assigned_to_user_id']]);

        return response()->json(['data' => $item->fresh(['assignedTo'])]);
    }
}
