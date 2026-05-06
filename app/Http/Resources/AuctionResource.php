<?php

namespace App\Http\Resources;

use App\Models\Auction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Auction */
class AuctionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'status' => $this->status,
            'display_status' => $this->displayStatus(),
            'starting_bid' => $this->starting_bid,
            'bid_increment' => $this->bid_increment,
            'current_high_amount' => $this->current_high_amount,
            'minimum_next_bid' => $this->minimumNextBidAmount(),
            'bid_count' => $this->bid_count,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'accepting_bids' => $this->displayAcceptingBids(),
            'auction_sheet_url' => $this->auction_sheet_url,
            'reserve_met' => $this->displayStatus() === 'ended' ? $this->reserveMet() : null,
            'sale_completed' => $this->saleCompleted(),
            'closed_by_reserve' => $this->closedByReserve(),
            'winning_bid_amount' => $this->saleCompleted() ? $this->current_high_amount : null,
            'listing' => new ListingResource($this->whenLoaded('listing')),
            'dealer' => new DealerSummaryResource($this->whenLoaded('dealer')),
            'recent_bids' => AuctionBidResource::collection($this->whenLoaded('bids')),
            'can_manage' => $request->user()?->can('manage', $this->resource) ?? false,
            'reserve_price' => $this->when($request->user()?->can('manage', $this->resource), $this->reserve_price),
            'leading_bid_id' => $this->when($request->user()?->can('manage', $this->resource), $this->leading_bid_id),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
