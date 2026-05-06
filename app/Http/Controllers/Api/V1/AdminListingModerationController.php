<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Models\ModerationQueueItem;
use App\Support\ListingMarketplaceIndexes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminListingModerationController extends Controller
{
    /** Paginated catalog for moderators: optional `status` (omit or `all` = every status). */
    public function index(Request $request): JsonResponse
    {
        $query = Listing::query()
            ->with(['category', 'brand', 'seller:id,name,email', 'dealer']);

        $status = (string) $request->query('status', 'all');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $rows = $query->latest()->paginate((int) $request->query('per_page', 25));

        return ListingResource::collection($rows)->response();
    }

    public function pending(Request $request): JsonResponse
    {
        $rows = Listing::query()
            ->where('status', 'pending_review')
            ->with(['category', 'brand', 'seller:id,name,email', 'dealer'])
            ->latest()
            ->paginate((int) $request->query('per_page', 25));

        return ListingResource::collection($rows)->response();
    }

    public function approve(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->status === 'pending_review', 422);

        $listing->update([
            'status' => 'active',
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        ListingMarketplaceIndexes::persistForListing($listing->fresh());

        ModerationQueueItem::query()
            ->where('queueable_type', 'listing')
            ->where('queueable_id', $listing->id)
            ->update(['status' => 'resolved']);

        return response()->json([
            'message' => 'Listing approved.',
            'data' => new ListingResource($listing->fresh(['category', 'brand', 'vehicleModel', 'dealer', 'media'])),
        ]);
    }

    public function reject(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->status === 'pending_review', 422);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $listing->update([
            'status' => 'rejected',
            'rejection_reason' => $data['reason'],
        ]);

        ListingMarketplaceIndexes::persistForListing($listing->fresh());

        ModerationQueueItem::query()
            ->where('queueable_type', 'listing')
            ->where('queueable_id', $listing->id)
            ->update(['status' => 'rejected']);

        return response()->json(['message' => 'Listing rejected.']);
    }

    public function disable(Listing $listing): JsonResponse
    {
        abort_if($listing->status === 'disabled', 422, 'Listing is already disabled.');

        $listing->update(['status' => 'disabled']);

        ListingMarketplaceIndexes::persistForListing($listing->fresh());

        return response()->json([
            'message' => 'Listing disabled.',
            'data' => new ListingResource($listing->fresh(['category', 'brand', 'vehicleModel', 'dealer', 'media'])),
        ]);
    }

    public function enable(Listing $listing): JsonResponse
    {
        abort_unless($listing->status === 'disabled', 422);

        if ($listing->approved_at) {
            $listing->update(['status' => 'active']);
        } else {
            $listing->update([
                'status' => 'pending_review',
                'rejection_reason' => null,
            ]);

            ModerationQueueItem::query()->firstOrCreate(
                [
                    'queueable_type' => 'listing',
                    'queueable_id' => $listing->id,
                ],
                [
                    'queue_type' => 'listing',
                    'status' => 'pending',
                ],
            );
        }

        ListingMarketplaceIndexes::persistForListing($listing->fresh());

        return response()->json([
            'message' => 'Listing re-enabled.',
            'data' => new ListingResource($listing->fresh(['category', 'brand', 'vehicleModel', 'dealer', 'media'])),
        ]);
    }
}
