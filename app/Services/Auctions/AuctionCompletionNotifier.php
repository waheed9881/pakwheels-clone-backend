<?php

namespace App\Services\Auctions;

use App\Models\Auction;
use App\Models\User;
use App\Notifications\AuctionEndedNotification;
use Illuminate\Support\Facades\DB;

final class AuctionCompletionNotifier
{
    /** Notify winner and listing creator once when an auction ends with a completed sale. */
    public function notifyStakeholders(Auction $auction): void
    {
        DB::transaction(function () use ($auction): void {
            /** @var Auction $locked */
            $locked = Auction::query()->whereKey($auction->id)->lockForUpdate()->firstOrFail();

            if ($locked->completion_notified_at !== null) {
                return;
            }

            if ($locked->status !== 'ended') {
                return;
            }

            if (! $locked->saleCompleted()) {
                return;
            }

            $locked->loadMissing(['leadingBid', 'listing']);

            $winnerUserId = $locked->leadingBid?->user_id;
            if ($winnerUserId === null) {
                return;
            }

            $winner = User::query()->find($winnerUserId);
            if ($winner === null) {
                return;
            }

            /** Listing seller (vehicle owner), not necessarily who published the auction lot. */
            $sellerUserId = $locked->listing?->user_id;
            $listingTitle = $locked->listing?->title;

            if ($sellerUserId !== null && (int) $sellerUserId === (int) $winnerUserId) {
                $winner->notify(new AuctionEndedNotification($locked, 'winner_and_seller', $listingTitle));
            } else {
                $winner->notify(new AuctionEndedNotification($locked, 'winner', $listingTitle));

                if ($sellerUserId !== null) {
                    $seller = User::query()->find($sellerUserId);
                    $seller?->notify(new AuctionEndedNotification($locked, 'seller', $listingTitle));
                }
            }

            $locked->forceFill(['completion_notified_at' => now()])->saveQuietly();
        });
    }
}
