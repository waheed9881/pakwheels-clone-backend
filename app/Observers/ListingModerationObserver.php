<?php

namespace App\Observers;

use App\Models\Listing;
use App\Models\ModerationQueueItem;

class ListingModerationObserver
{
    public function created(Listing $listing): void
    {
        if ($listing->status !== 'pending_review') {
            return;
        }

        ModerationQueueItem::query()->firstOrCreate(
            [
                'queueable_type' => 'listing',
                'queueable_id' => $listing->id,
            ],
            [
                'queue_type' => 'listing',
                'status' => 'pending',
            ],
        );
    }
}
