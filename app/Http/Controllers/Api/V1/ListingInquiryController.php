<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingInquiry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingInquiryController extends Controller
{
    public function store(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('view', $listing);

        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:5000'],
            'offer_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        abort_if($listing->user_id === $request->user()->id, 422, 'Cannot inquire on your own listing.');

        $inquiry = ListingInquiry::create([
            'listing_id' => $listing->id,
            'buyer_user_id' => $request->user()->id,
            'message' => $data['message'] ?? null,
            'offer_amount' => $data['offer_amount'] ?? null,
            'status' => 'open',
        ]);

        $listing->increment('inquiry_count');

        return response()->json(['data' => $inquiry], 201);
    }

    public function indexSeller(Request $request): JsonResponse
    {
        $q = ListingInquiry::query()
            ->whereHas('listing', fn ($l) => $l->where('user_id', $request->user()->id))
            ->with(['listing:id,public_id,title', 'buyer:id,name,email'])
            ->latest();

        return response()->json(['data' => $q->paginate(30)]);
    }
}
