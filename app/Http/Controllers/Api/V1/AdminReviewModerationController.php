<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ModerationQueueItem;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReviewModerationController extends Controller
{
    public function pending(Request $request): JsonResponse
    {
        $rows = Review::query()
            ->whereNull('approved_at')
            ->with(['reviewer:id,name,email', 'reviewable'])
            ->latest()
            ->paginate((int) $request->query('per_page', 25));

        return response()->json(['data' => $rows]);
    }

    public function approve(Review $review): JsonResponse
    {
        $review->update(['approved_at' => now(), 'moderator_note' => null]);
        ModerationQueueItem::query()
            ->where('queueable_type', 'review')
            ->where('queueable_id', $review->id)
            ->update(['status' => 'resolved']);

        return response()->json(['message' => 'Review approved.', 'data' => $review]);
    }

    public function reject(Request $request, Review $review): JsonResponse
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $review->update([
            'approved_at' => null,
            'moderator_note' => $data['note'] ?? 'Rejected',
        ]);
        ModerationQueueItem::query()
            ->where('queueable_type', 'review')
            ->where('queueable_id', $review->id)
            ->update(['status' => 'rejected']);

        return response()->json(['message' => 'Review hidden from public catalog.']);
    }
}
