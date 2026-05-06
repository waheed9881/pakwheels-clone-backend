<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuctionResource;
use App\Http\Resources\AuctionSummaryResource;
use App\Models\Auction;
use App\Models\Employee;
use App\Models\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

class DealerAuctionController extends Controller
{
    private function managedDealerIds(Request $request): array
    {
        $user = $request->user();

        $ids = $user->ownedDealers()->pluck('id')
            ->merge($user->dealerStaffLinks()->pluck('dealer_id'));

        $payrollDealerId = Employee::query()
            ->where('user_id', $user->id)
            ->whereNotNull('dealer_id')
            ->value('dealer_id');
        if ($payrollDealerId !== null) {
            $ids->push((int) $payrollDealerId);
        }

        return $ids->unique()->values()->all();
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $ids = $this->managedDealerIds($request);

        $query = Auction::query()
            ->with(['listing.coverMedia', 'dealer'])
            ->when($ids !== [], fn ($q) => $q->whereIn('dealer_id', $ids))
            ->when($ids === [], fn ($q) => $q->whereRaw('1 = 0'))
            ->latest();

        $paginator = $query->paginate((int) $request->query('per_page', 24))->withQueryString();

        return AuctionSummaryResource::collection($paginator);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'listing_public_id' => ['required', 'uuid', 'exists:listings,public_id'],
            'starting_bid' => ['required', 'numeric', 'min:1'],
            'bid_increment' => ['nullable', 'numeric', 'min:1'],
            'reserve_price' => ['nullable', 'numeric', 'min:1'],
            'auction_sheet_url' => ['nullable', 'string', 'max:2048'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'required_without:duration_minutes'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:10080'],
        ]);

        $listing = Listing::query()->where('public_id', $data['listing_public_id'])->firstOrFail();

        abort_unless($listing->dealer_id, 422, 'Only showroom inventory can be listed for dealer auction.');
        abort_unless($request->user()->managesDealer($listing->dealer), 403);

        abort_unless($listing->approved_at, 422, 'Approve the listing before starting an auction.');
        abort_if($listing->status !== 'active', 422, 'Only active listings can be auctioned.');

        abort_unless(
            in_array($listing->listing_type, ['used_car', 'new_car'], true),
            422,
            'Auctions are supported for passenger vehicles only.',
        );

        $startsAt = isset($data['starts_at']) ? Carbon::parse($data['starts_at']) : null;
        if (! empty($data['duration_minutes'])) {
            $base = $startsAt ? $startsAt->copy() : now();
            $endsAt = $base->copy()->addMinutes((int) $data['duration_minutes']);
        } else {
            $endsAt = Carbon::parse($data['ends_at']);
        }

        abort_if($endsAt->lte(now()->addMinutes(15)), 422, 'End time must be at least 15 minutes from now.');
        if ($startsAt) {
            abort_if($startsAt->lte(now()), 422, 'Start time must be in the future when provided.');
            abort_unless($endsAt->gt($startsAt), 422, 'End time must be after the start time.');
        }

        abort_if(
            Auction::query()
                ->where('listing_id', $listing->id)
                ->whereIn('status', ['scheduled', 'active'])
                ->exists(),
            422,
            'This vehicle already has a live auction.',
        );

        $bidIncrement = isset($data['bid_increment']) ? number_format((float) $data['bid_increment'], 2, '.', '') : '5000.00';

        $reserve = isset($data['reserve_price']) ? number_format((float) $data['reserve_price'], 2, '.', '') : null;
        if ($reserve !== null && bccomp($reserve, number_format((float) $data['starting_bid'], 2, '.', ''), 2) < 0) {
            abort(422, 'Reserve price cannot be below the starting bid.');
        }

        $status = $startsAt ? 'scheduled' : 'active';

        $auction = Auction::create([
            'dealer_id' => $listing->dealer_id,
            'listing_id' => $listing->id,
            'created_by_user_id' => $request->user()->id,
            'starting_bid' => number_format((float) $data['starting_bid'], 2, '.', ''),
            'bid_increment' => $bidIncrement,
            'reserve_price' => $reserve,
            'auction_sheet_url' => $data['auction_sheet_url'] ?? null,
            'status' => $status,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        $auction->load(['listing.media', 'listing.category', 'listing.brand', 'listing.vehicleModel', 'dealer']);

        return response()->json([
            'message' => 'Auction published.',
            'data' => new AuctionResource($auction),
        ], 201);
    }

    public function cancel(Request $request, Auction $auction): JsonResponse
    {
        $this->authorize('manage', $auction);

        abort_unless(in_array($auction->status, ['scheduled', 'active'], true), 422, 'Only live auctions can be cancelled.');

        $auction->status = 'cancelled';
        $auction->save();

        return response()->json([
            'message' => 'Auction cancelled.',
            'data' => new AuctionResource($auction->load(['listing.coverMedia', 'dealer'])),
        ]);
    }
}
