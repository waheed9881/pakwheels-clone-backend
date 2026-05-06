<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Support\ListingMarketplaceIndexes;
use Illuminate\Console\Command;

class ReindexListingMarketplaceFilters extends Command
{
    protected $signature = 'listings:reindex-marketplace-filters';

    protected $description = 'Recompute assembly_type, registration_region, and feature tags for used_car / used_bike listings';

    public function handle(): int
    {
        $processed = 0;
        Listing::query()
            ->whereIn('listing_type', ['used_car', 'used_bike'])
            ->orderBy('id')
            ->chunkById(200, function ($chunk) use (&$processed): void {
                foreach ($chunk as $listing) {
                    ListingMarketplaceIndexes::persistForListing($listing);
                    $processed++;
                }
            });

        $this->info("Reindexed {$processed} listings.");

        return Command::SUCCESS;
    }
}
