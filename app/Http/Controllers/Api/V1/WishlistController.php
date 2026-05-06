<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListingResource;
use App\Models\Listing;
use App\Models\Wishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $ids = Wishlist::where('user_id', $request->user()->id)->pluck('listing_id');

        $listings = Listing::query()
            ->whereIn('id', $ids)
            ->publicCatalog()
            ->with(['category', 'brand', 'dealer', 'media'])
            ->paginate((int) $request->query('per_page', 30));

        return ListingResource::collection($listings)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_id' => ['nullable', 'integer', 'exists:listings,id'],
            'listing_public_id' => ['nullable', 'string', 'max:64'],
        ]);

        abort_if(empty($data['listing_id']) && ! ($request->filled('listing_public_id')), 422, 'listing_id or listing_public_id required.');

        $listing = $request->filled('listing_public_id')
            ? Listing::query()->where('public_id', $data['listing_public_id'])->firstOrFail()
            : Listing::findOrFail((int) $data['listing_id']);
        abort_unless($listing->status === 'active' && $listing->approved_at, 422, 'Listing not available.');

        Wishlist::firstOrCreate([
            'user_id' => $request->user()->id,
            'listing_id' => $listing->id,
        ]);

        return response()->json(['message' => 'Saved to wishlist.'], 201);
    }

    public function destroy(Request $request, Listing $listing): JsonResponse
    {
        Wishlist::where('user_id', $request->user()->id)->where('listing_id', $listing->id)->delete();

        return response()->json(['message' => 'Removed from wishlist.']);
    }
}
