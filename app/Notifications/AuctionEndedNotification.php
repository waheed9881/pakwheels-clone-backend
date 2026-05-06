<?php

namespace App\Notifications;

use App\Models\Auction;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AuctionEndedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Auction $auction,
        public readonly string $perspective,
        public readonly ?string $listingTitle,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $label = $this->listingTitle ?: 'Your listing';

        return match ($this->perspective) {
            'winner' => [
                'kind' => 'auction_ended',
                'auction_public_id' => $this->auction->public_id,
                'title' => 'You bought this vehicle (auction)',
                'body' => "Your winning bid on «{$label}» completed — the sale is confirmed.",
            ],
            'seller' => [
                'kind' => 'auction_ended',
                'auction_public_id' => $this->auction->public_id,
                'title' => 'Your vehicle sold (auction)',
                'body' => "«{$label}» sold via auction at the winning bid.",
            ],
            'winner_and_seller' => [
                'kind' => 'auction_ended',
                'auction_public_id' => $this->auction->public_id,
                'title' => 'Auction closed — your bid won',
                'body' => "«{$label}» closed successfully and your bid is the highest.",
            ],
            default => [
                'kind' => 'auction_ended',
                'auction_public_id' => $this->auction->public_id,
                'title' => 'Auction ended',
                'body' => "«{$label}» has closed.",
            ],
        };
    }
}
