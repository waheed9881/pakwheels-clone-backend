<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\ListingMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fixes catalog blur when CSV stored tiny Bikroy thumbs first: only renumbers sort_order.
 * Does not delete listing_media rows, listings, or any other tables.
 */
class ReorderListingMediaByResolution extends Command
{
    protected $signature = 'listings:reorder-media-by-resolution {--dry-run : Report how many listings would change without writing}';

    protected $description = 'Re-order listing images by embedded /WxH/cropped size (e.g. Bikroy CDN) so the cover is the largest variant — safe, no deletions.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $wouldChange = 0;
        $updates = 0;

        Listing::query()
            ->select('id')
            ->has('media', '>=', 2)
            ->chunkById(250, function ($listings) use ($dry, &$wouldChange, &$updates): void {
                foreach ($listings as $listing) {
                    $rows = $listing->media()
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->get(['id', 'listing_id', 'path', 'sort_order']);

                    if ($rows->count() <= 1) {
                        continue;
                    }

                    $indexed = [];
                    foreach ($rows as $idx => $m) {
                        $indexed[] = ['m' => $m, 'i' => $idx];
                    }

                    usort($indexed, function (array $a, array $b): int {
                        $sa = $this->urlPixelScore($a['m']->path);
                        $sb = $this->urlPixelScore($b['m']->path);
                        if ($sb !== $sa) {
                            return $sb <=> $sa;
                        }

                        return $a['i'] <=> $b['i'];
                    });

                    $permChanged = false;
                    foreach ($indexed as $newOrder => $pack) {
                        if ((int) $pack['m']->sort_order !== $newOrder) {
                            $permChanged = true;
                            break;
                        }
                    }

                    if (! $permChanged) {
                        continue;
                    }

                    $wouldChange++;
                    if ($dry) {
                        continue;
                    }

                    DB::transaction(function () use ($indexed, &$updates): void {
                        foreach ($indexed as $newOrder => $pack) {
                            /** @var ListingMedia $media */
                            $media = $pack['m'];
                            if ((int) $media->sort_order !== $newOrder) {
                                ListingMedia::query()->whereKey($media->id)->update(['sort_order' => $newOrder]);
                                $updates++;
                            }
                        }
                    });
                }
            });

        if ($dry) {
            $this->info("Dry run: {$wouldChange} listing(s) would get media order updated (0 rows deleted).");

            return self::SUCCESS;
        }

        $this->info("Updated sort_order on {$updates} media row(s) across {$wouldChange} listing(s). No rows removed.");

        return self::SUCCESS;
    }

    private function urlPixelScore(string $path): int
    {
        if (preg_match('#/(\d+)/(\d+)/cropped\.#i', $path, $m)) {
            return max(1, (int) $m[1] * (int) $m[2]);
        }

        return 0;
    }
}
