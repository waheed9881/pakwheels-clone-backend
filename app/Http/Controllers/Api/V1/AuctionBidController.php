<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuctionBidResource;
use App\Models\Auction;
use App\Models\AuctionBid;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuctionBidController extends Controller
{
    public function store(Request $request, Auction $auction): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $user = $request->user();

        $bid = DB::transaction(function () use ($auction, $data, $user): AuctionBid {
            /** @var Auction $locked */
            $locked = Auction::query()->whereKey($auction->id)->lockForUpdate()->firstOrFail();

            $locked->syncTemporalState();
            $locked->refresh();

            abort_unless($locked->isAcceptingBids(), 422, 'This auction is not accepting bids right now.');

            abort_if(
                $user->managesDealer($locked->dealer),
                422,
                'Showroom team members cannot bid on auctions from their own dealership.',
            );

            $min = $locked->minimumNextBidAmount();
            $amountStr = number_format((float) $data['amount'], 2, '.', '');
            abort_if(bccomp($amountStr, $min, 2) < 0, 422, 'Bid must be at least '.$min.'.');

            $bid = AuctionBid::create([
                'auction_id' => $locked->id,
                'user_id' => $user->id,
                'amount' => $amountStr,
            ]);

            $locked->current_high_amount = $amountStr;
            $locked->leading_bid_id = $bid->id;
            $locked->bid_count = ((int) $locked->bid_count) + 1;
            $locked->save();

            // Instant close: if reserve is reached, hammer falls immediately.
            if ($locked->reserveMet() === true) {
                $locked->closeAsSold();
            }

            return $bid;
        });

        return response()->json([
            'data' => new AuctionBidResource($bid->load('user:id,name')),
            'message' => 'Bid placed.',
        ], 201);
    }
}
