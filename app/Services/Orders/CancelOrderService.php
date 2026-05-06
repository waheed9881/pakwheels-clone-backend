<?php

namespace App\Services\Orders;

use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelOrderService
{
    public function cancel(Order $order, User $actor): void
    {
        if ($order->buyer_user_id !== $actor->id && ! $actor->hasAnyRole(['super_admin', 'admin'])) {
            throw ValidationException::withMessages(['order' => ['Forbidden.']]);
        }

        if (! in_array($order->status, ['pending'], true)) {
            throw ValidationException::withMessages(['order' => ['Only pending orders can be cancelled.']]);
        }

        DB::transaction(function () use ($order): void {
            $order->loadMissing(['items.inventoryReservations.inventory']);

            foreach ($order->items as $item) {
                foreach ($item->inventoryReservations as $reservation) {
                    if ($reservation->status !== 'reserved') {
                        continue;
                    }

                    $inventory = $reservation->inventory;
                    $inventory->decrement('quantity_reserved', $reservation->quantity);
                    $reservation->update(['status' => 'released']);
                }
            }

            $order->update(['status' => 'cancelled']);
        });
    }
}
