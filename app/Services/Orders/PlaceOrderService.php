<?php

namespace App\Services\Orders;

use App\Models\Inventory;
use App\Models\InventoryReservation;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Notifications\OrderPlacedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlaceOrderService
{
    /**
     * @param  array<int, array{listing_id:int, quantity?:int}>  $lines
     */
    public function place(User $buyer, array $lines): Order
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => ['Cart is empty.']]);
        }

        return DB::transaction(function () use ($buyer, $lines): Order {
            $listingIds = collect($lines)->pluck('listing_id')->unique()->values()->all();
            $listings = Listing::query()
                ->whereIn('id', $listingIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = '0';

            $order = Order::create([
                'buyer_user_id' => $buyer->id,
                'seller_user_id' => null,
                'dealer_id' => null,
                'status' => 'pending',
                'subtotal' => 0,
                'tax_amount' => 0,
                'total' => 0,
                'currency' => 'BDT',
            ]);

            foreach ($lines as $line) {
                $qty = max(1, (int) ($line['quantity'] ?? 1));
                /** @var Listing|null $listing */
                $listing = $listings->get($line['listing_id']);
                if (! $listing) {
                    throw ValidationException::withMessages(['lines' => ['Invalid listing in order.']]);
                }

                if ($listing->status !== 'active' || ! $listing->approved_at) {
                    throw ValidationException::withMessages(['lines' => ['Listing is not purchasable: '.$listing->title]]);
                }

                if ($listing->user_id === $buyer->id) {
                    throw ValidationException::withMessages(['lines' => ['You cannot order your own listing.']]);
                }

                if ($order->seller_user_id === null) {
                    $order->seller_user_id = $listing->user_id;
                    $order->dealer_id = $listing->dealer_id;
                    $order->currency = $listing->currency;
                    $order->save();
                } elseif ($listing->user_id !== $order->seller_user_id) {
                    throw ValidationException::withMessages([
                        'lines' => ['All items in one order must be from the same seller.'],
                    ]);
                }

                $unitPrice = (string) ($listing->price ?? '0');
                $lineTotal = bcmul($unitPrice, (string) $qty, 2);
                $subtotal = bcadd($subtotal, $lineTotal, 2);

                $item = OrderItem::create([
                    'order_id' => $order->id,
                    'listing_id' => $listing->id,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ]);

                $inventory = Inventory::query()
                    ->where('listing_id', $listing->id)
                    ->lockForUpdate()
                    ->first();

                if ($inventory) {
                    if ($inventory->availableQuantity() < $qty) {
                        throw ValidationException::withMessages(['lines' => ['Insufficient stock for: '.$listing->title]]);
                    }

                    $inventory->increment('quantity_reserved', $qty);

                    InventoryReservation::create([
                        'inventory_id' => $inventory->id,
                        'order_item_id' => $item->id,
                        'quantity' => $qty,
                        'status' => 'reserved',
                    ]);
                }
            }

            $order->update([
                'subtotal' => $subtotal,
                'tax_amount' => '0',
                'total' => $subtotal,
            ]);

            $fresh = $order->fresh(['items.listing', 'buyer', 'seller']);
            $this->notifyStakeholders($fresh);

            return $fresh;
        });
    }

    private function notifyStakeholders(?Order $order): void
    {
        if ($order === null) {
            return;
        }

        $order->loadMissing(['buyer', 'seller', 'items.listing']);
        $buyer = $order->buyer;
        $seller = $order->seller;
        if ($buyer === null || $seller === null) {
            return;
        }

        $summary = $order->items
            ->map(fn (OrderItem $item): ?string => $item->listing?->title)
            ->filter()
            ->unique()
            ->implode(', ');
        if ($summary === '') {
            $summary = null;
        }

        $buyer->notify(new OrderPlacedNotification($order, 'buyer', $summary));
        if ((int) $seller->id !== (int) $buyer->id) {
            $seller->notify(new OrderPlacedNotification($order, 'seller', $summary));
        }
    }
}
