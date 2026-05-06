<?php

namespace App\Observers;

use App\Models\Inventory;

class InventoryObserver
{
    public function saved(Inventory $inventory): void
    {
        if (! $inventory->listing_id) {
            return;
        }

        $available = $inventory->availableQuantity();

        $nextStock = match (true) {
            $inventory->quantity_on_hand <= 0 => 'out_of_stock',
            $inventory->low_stock_threshold > 0 && $available <= $inventory->low_stock_threshold => 'low_stock',
            $available <= 0 && $inventory->quantity_reserved > 0 => 'reserved',
            default => 'in_stock',
        };

        if ($inventory->stock_status !== $nextStock) {
            $inventory->forceFill(['stock_status' => $nextStock])->saveQuietly();
        }

        $listing = $inventory->listing()->first();
        if (! $listing || $inventory->quantity_on_hand > 0) {
            return;
        }

        if ($inventory->auto_pause_when_oos && $listing->status === 'active') {
            $listing->forceFill(['status' => 'paused'])->saveQuietly();

            return;
        }

        if ($inventory->auto_hide_when_oos && $listing->status === 'active') {
            $listing->forceFill(['status' => 'paused'])->saveQuietly();

            return;
        }

        if ($inventory->mark_sold_when_oos && $listing->status !== 'sold') {
            $listing->forceFill(['status' => 'sold'])->saveQuietly();
        }
    }
}
