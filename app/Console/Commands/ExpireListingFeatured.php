<?php

namespace App\Console\Commands;

use App\Models\Listing;
use Illuminate\Console\Command;

class ExpireListingFeatured extends Command
{
    protected $signature = 'listings:expire-featured';

    protected $description = 'Clear featured flag when featured_until is in the past';

    public function handle(): int
    {
        $n = Listing::query()
            ->where('featured', true)
            ->whereNotNull('featured_until')
            ->where('featured_until', '<=', now())
            ->update(['featured' => false]);

        if ($n > 0) {
            $this->info("Expired featured on {$n} listing(s).");
        }

        return self::SUCCESS;
    }
}
