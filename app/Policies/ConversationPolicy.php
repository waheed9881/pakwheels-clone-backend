<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Dealer;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($conversation->participants()->where('user_id', $user->id)->exists()) {
            return true;
        }

        if ($conversation->listing_id === null && $conversation->dealer_id !== null) {
            $dealer = Dealer::query()->find($conversation->dealer_id);

            return $dealer !== null && $user->managesDealer($dealer);
        }

        if ($conversation->listing_id !== null) {
            $conversation->loadMissing('listing.dealer');
            $listing = $conversation->listing;
            if ($listing !== null && $listing->dealer_id !== null) {
                $dealer = $listing->dealer;
                if ($dealer !== null) {
                    return $user->managesDealer($dealer);
                }
            }
        }

        return false;
    }

    public function sendMessage(User $user, Conversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
