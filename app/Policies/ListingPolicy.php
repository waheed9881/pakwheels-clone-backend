<?php

namespace App\Policies;

use App\Models\Listing;
use App\Models\User;

class ListingPolicy
{
    public function view(?User $user, Listing $listing): bool
    {
        if ($user?->hasAnyRole(['super_admin', 'admin', 'moderator'])) {
            return true;
        }

        if ($listing->status === 'sold' && $listing->approved_at) {
            return true;
        }

        if ($listing->status === 'active' && $listing->approved_at) {
            return true;
        }

        return $user !== null && $this->manage($user, $listing);
    }

    public function create(User $user): bool
    {
        return $user->status === 'active';
    }

    public function update(User $user, Listing $listing): bool
    {
        return $this->manage($user, $listing);
    }

    public function delete(User $user, Listing $listing): bool
    {
        return $this->manage($user, $listing);
    }

    private function manage(User $user, Listing $listing): bool
    {
        if ($user->id === $listing->user_id) {
            return true;
        }

        if ($listing->dealer_id) {
            $dealer = $listing->dealer;
            if ($dealer) {
                return $user->managesDealer($dealer);
            }
        }

        return $user->hasRole(['super_admin', 'admin', 'moderator']);
    }
}
