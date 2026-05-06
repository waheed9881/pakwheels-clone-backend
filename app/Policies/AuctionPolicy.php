<?php

namespace App\Policies;

use App\Models\Auction;
use App\Models\User;

class AuctionPolicy
{
    public function view(?User $user, Auction $auction): bool
    {
        if ($user !== null && $this->manage($user, $auction)) {
            return true;
        }

        if ($auction->status === 'cancelled') {
            return false;
        }

        $listing = $auction->listing;
        if ($listing === null) {
            return false;
        }

        return app(ListingPolicy::class)->view($user, $listing);
    }

    public function manage(User $user, Auction $auction): bool
    {
        return $user->managesDealer($auction->dealer);
    }
}
