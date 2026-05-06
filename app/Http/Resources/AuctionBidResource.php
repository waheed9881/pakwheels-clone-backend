<?php

namespace App\Http\Resources;

use App\Models\AuctionBid;
use App\Support\BidderMask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuctionBid */
class AuctionBidResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'created_at' => $this->created_at,
            'bidder_label' => $this->whenLoaded('user', fn () => BidderMask::label((string) $this->user->name)),
            'is_mine' => $request->user()?->id === $this->user_id,
        ];
    }
}
