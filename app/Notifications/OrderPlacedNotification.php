<?php

namespace App\Notifications;

use App\Models\Listing;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderPlacedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly string $perspective,
        public readonly ?string $listingSummary,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $this->order->loadMissing(['items.listing']);
        /** @var Listing|null $primary */
        $primary = $this->order->items->first()?->listing;
        $label = $this->listingSummary ?: ($primary?->title ?? 'your order');

        $listingHref = null;
        if ($primary) {
            $prefix = $primary->listing_type === 'new_car' ? '/new-cars/' : '/listings/';
            $listingHref = $prefix.$primary->public_id;
        }

        return match ($this->perspective) {
            'buyer' => [
                'kind' => 'order_placed',
                'order_public_id' => $this->order->public_id,
                'listing_href' => $listingHref,
                'title' => 'Purchase recorded',
                'body' => "Your order for «{$label}» was placed (total {$this->order->total} {$this->order->currency}).",
            ],
            'seller' => [
                'kind' => 'order_placed',
                'order_public_id' => $this->order->public_id,
                'listing_href' => $listingHref,
                'title' => 'Your listing was ordered',
                'body' => "A buyer placed an order for «{$label}» (total {$this->order->total} {$this->order->currency}).",
            ],
            default => [
                'kind' => 'order_placed',
                'order_public_id' => $this->order->public_id,
                'listing_href' => $listingHref,
                'title' => 'Order update',
                'body' => 'Your order has been updated.',
            ],
        };
    }
}
