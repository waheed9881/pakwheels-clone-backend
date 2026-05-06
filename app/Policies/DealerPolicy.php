<?php

namespace App\Policies;

use App\Models\Dealer;
use App\Models\User;

class DealerPolicy
{
    public function create(User $user): bool
    {
        return $user->status === 'active' && ! $user->ownedDealers()->exists();
    }

    public function manage(User $user, Dealer $dealer): bool
    {
        return $user->managesDealer($dealer);
    }

    public function update(User $user, Dealer $dealer): bool
    {
        return $this->manage($user, $dealer);
    }
}
