<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\BrandNewsItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Editorial / blog posts for the Bangladesh vehicle marketplace (BanglarChaka demo content).
 *
 * Depends on migrations creating `brand_news_items` and the `cover_image_path` column
 * (`2026_05_01_140210_*` and `2026_05_04_120000_add_cover_image_path_to_brand_news_items_table`).
 */
class BrandNewsSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('brand_news_items')) {
            if ($this->command) {
                $this->command->warn('Skipping BrandNewsSeeder: table brand_news_items does not exist. Run migrations first.');
            }

            return;
        }

        if (! Schema::hasColumn('brand_news_items', 'cover_image_path')) {
            if ($this->command) {
                $this->command->warn('Skipping BrandNewsSeeder: column cover_image_path is missing. Run `php artisan migrate`.');
            }

            return;
        }

        $brands = Brand::query()->orderBy('name')->get();
        if ($brands->isEmpty()) {
            if ($this->command) {
                $this->command->warn('Skipping BrandNewsSeeder: no brands in database. Run catalog seeders first.');
            }

            return;
        }

        foreach (BrandNewsArticleCatalog::articles() as $index => $post) {
            $brand = $brands[$index % $brands->count()];

            BrandNewsItem::query()->updateOrCreate(
                ['slug' => $post['slug']],
                [
                    'brand_id' => $brand->id,
                    'title' => $post['title'],
                    'excerpt' => $post['excerpt'],
                    'cover_image_path' => $post['cover'],
                    'body' => $post['body'],
                    'published_at' => now()->subDays(($index % 120) + 1),
                ]
            );
        }
    }
}
