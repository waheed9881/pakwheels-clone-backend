<?php

use App\Models\Listing;
use App\Support\ListingMarketplaceIndexes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $ids = Listing::query()
            ->where('status', 'pending_review')
            ->whereNull('approved_at')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $now = now();

        Listing::query()->whereIn('id', $ids)->update([
            'status' => 'active',
            'approved_at' => $now,
            'rejection_reason' => null,
            'updated_at' => $now,
        ]);

        DB::table('moderation_queue_items')
            ->where('queueable_type', 'listing')
            ->whereIn('queueable_id', $ids->all())
            ->update(['status' => 'resolved', 'updated_at' => $now]);

        foreach ($ids as $id) {
            $listing = Listing::query()->find($id);
            if ($listing) {
                ListingMarketplaceIndexes::persistForListing($listing);
            }
        }
    }

    public function down(): void
    {
        // Irreversible: prior pending state is not recorded.
    }
};
