<?php

namespace App\Console\Commands;

use App\Models\Auction;
use Illuminate\Console\Command;

class SyncAuctionStatus extends Command
{
    protected $signature = 'auctions:sync-status';

    protected $description = 'Activate scheduled auctions and close expired ones (persist status transitions)';

    public function handle(): int
    {
        $changed = 0;

        Auction::query()
            ->whereIn('status', ['scheduled', 'active'])
            ->chunkById(100, function ($auctions) use (&$changed): void {
                foreach ($auctions as $auction) {
                    $before = $auction->status;
                    $auction->syncTemporalState();
                    $auction->refresh();
                    if ($auction->status !== $before) {
                        $changed++;
                    }
                }
            });

        if ($changed > 0) {
            $this->info("Updated {$changed} auction row(s).");
        }

        return self::SUCCESS;
    }
}
