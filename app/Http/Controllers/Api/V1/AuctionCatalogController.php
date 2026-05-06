<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuctionResource;
use App\Http\Resources\AuctionSummaryResource;
use App\Models\Auction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuctionCatalogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Auction::query()
            ->with(['listing.coverMedia', 'dealer'])
            ->whereHas('listing', fn ($q) => $q->publicCatalog())
            ->whereIn('status', ['scheduled', 'active', 'ended']);

        if ($request->filled('dealer_slug')) {
            $query->whereHas('dealer', fn ($q) => $q->where('slug', $request->query('dealer_slug')));
        }

        $sort = $request->query('sort', 'ending_soon');
        match ($sort) {
            'newest' => $query->latest(),
            'most_bids' => $query->orderByDesc('bid_count')->orderBy('ends_at'),
            default => $query->orderBy('ends_at'),
        };

        $paginator = $query->paginate((int) $request->query('per_page', 18))->withQueryString();

        return AuctionSummaryResource::collection($paginator);
    }

    public function show(Request $request, Auction $auction): AuctionResource
    {
        $auction->syncTemporalState();
        $auction->refresh();

        $auction->loadMissing('listing');
        $this->authorizeForUser($request->user('sanctum'), 'view', $auction);

        $auction->load([
            'dealer',
            'listing.category',
            'listing.brand',
            'listing.vehicleModel',
            'listing.dealer',
            'listing.inventory',
            'listing.media',
            'listing.seller',
        ]);

        $auction->load([
            'bids' => fn ($q) => $q->with('user:id,name')->orderByDesc('created_at')->limit(80),
        ]);

        return new AuctionResource($auction);
    }
}
