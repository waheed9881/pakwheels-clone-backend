<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($user->hasAnyRole(['super_admin', 'admin', 'moderator'])) {
            return true;
        }

        if ($user->id === $order->buyer_user_id) {
            return true;
        }

        if ($user->id === $order->seller_user_id) {
            return true;
        }

        if ($order->dealer_id) {
            $dealer = $order->dealer;
            if ($dealer && $user->managesDealer($dealer)) {
                return true;
            }
        }

        return false;
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->id === $order->buyer_user_id || $user->hasAnyRole(['super_admin', 'admin']);
    }
}
