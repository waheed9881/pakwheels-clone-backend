<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Listing;
use App\Support\ListingMarketplaceIndexes;
use Database\Seeders\Concerns\ImportsBanglarChakaCsvRows;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Optional BanglarChaka motorcycles CSV — same column layout as the vehicles export.
 * All rows import as listing_type used_bike with condition "used".
 */
class BanglarChakaBikesCsvSeeder extends Seeder
{
    use ImportsBanglarChakaCsvRows;

    public function run(): void
    {
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }

        $path = $this->resolveBikesCsvPath();
        if ($path === null) {
            $this->command?->info('No banglarchaka_bikes_clean.csv found — skip bike-only import (optional).');

            return;
        }

        $usedBikes = Category::query()->where('slug', 'used-bikes')->first();
        if (! $usedBikes) {
            $this->command?->warn('Category used-bikes missing — skip BanglarChakaBikesCsvSeeder.');

            return;
        }

        $limitRaw = env('BANGLARCHAKA_BIKES_CSV_LIMIT');
        if ($limitRaw === null || $limitRaw === '') {
            $limitRaw = env('BIKROY_BIKES_CSV_LIMIT');
        }
        $limit = $limitRaw !== null && $limitRaw !== '' ? (int) $limitRaw : null;
        if ($limit !== null && $limit <= 0) {
            $limit = null;
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            $this->command?->warn('Cannot open bikes CSV: '.$path);

            return;
        }

        $header = fgetcsv($fh);
        if ($header === false) {
            fclose($fh);
            $this->command?->warn('Bikes CSV has no header: '.$path);

            return;
        }

        $header = array_map(function ($cell): mixed {
            if (! is_string($cell)) {
                return $cell;
            }
            $t = trim($cell);

            return preg_replace('/^\xEF\xBB\xBF/', '', $t) ?? $t;
        }, $header);

        $processed = 0;
        DB::disableQueryLog();

        while (($row = fgetcsv($fh)) !== false) {
            if ($limit !== null && $processed >= $limit) {
                break;
            }

            $row = $this->normalizeCsvRow($row, $header);
            if ($row === null) {
                continue;
            }

            /** @var array<string, string> $data */
            $data = array_combine($header, $row);
            if ($data === false) {
                continue;
            }
            $adId = trim((string) ($data['ad_id'] ?? ''));
            if ($adId === '') {
                continue;
            }

            $slug = 'banglarchaka-bike-'.$adId;

            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            $sellerUserId = $this->resolveSellerUserId($data);
            $brandId = $this->resolveBikeBrandId($data['brand'] ?? '');
            $vehicleModelId = $this->resolveVehicleModelId($brandId, $data['model'] ?? '');

            $price = $this->parseDecimal($data['price_number'] ?? null);
            $year = $this->parseYear($data['model_year'] ?? null);
            $mileage = $this->parseKm($data['kilometers_run'] ?? $data['property_kilometers_run'] ?? '');
            $fuelRaw = (string) ($data['fuel_type'] ?? $data['property_fuel_type'] ?? '');
            $transmission = $this->normalizeTransmission((string) ($data['transmission'] ?? $data['property_transmission'] ?? ''));
            $fuelType = $this->primaryFuel($fuelRaw);
            $city = trim((string) ($data['location'] ?? $data['property_location'] ?? ''));
            $city = $city !== '' ? $city : null;

            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '') {
                $description = $title.' — imported from BanglarChaka bikes dataset.';
            }

            $registrationYear = $this->parseYear($data['registration_year'] ?? $data['property_registration_year'] ?? null);

            $dynamic = [
                'source' => 'banglarchaka_bikes_clean.csv',
                'source_ad_id' => $adId,
                'trim_edition' => $this->nz($data['trim_edition'] ?? null),
                'body_type' => $this->nz($data['body_type'] ?? $data['property_body_type'] ?? null),
                'engine_capacity' => $this->nz($data['engine_capacity'] ?? $data['property_engine_capacity'] ?? null),
                'fuel_types_raw' => $fuelRaw !== '' ? $fuelRaw : null,
                'seller_type' => $this->nz($data['seller_type'] ?? null),
                'posted_time' => $this->nz($data['posted_time'] ?? null),
                'category_raw' => $this->nz($data['category'] ?? null),
                'external_url' => $this->nz($data['url'] ?? null),
                'registration_year' => $registrationYear,
                'image_count' => $this->parseDecimal($data['image_count'] ?? null),
            ];
            $dynamic = array_filter($dynamic, fn ($v) => $v !== null && $v !== '');

            $searchBlob = strtolower(implode(' ', array_filter([
                $title,
                (string) ($data['brand'] ?? ''),
                (string) ($data['model'] ?? ''),
                (string) ($data['trim_edition'] ?? ''),
                $city,
            ])));

            $listing = Listing::query()->firstOrNew(['slug' => $slug]);
            if (! $listing->exists) {
                $listing->public_id = (string) Str::uuid();
            }

            $listing->fill([
                'user_id' => $sellerUserId,
                'dealer_id' => null,
                'category_id' => $usedBikes->id,
                'brand_id' => $brandId,
                'vehicle_model_id' => $vehicleModelId,
                'listing_type' => 'used_bike',
                'title' => $title,
                'description' => $description,
                'price' => $price,
                'currency' => 'BDT',
                'condition' => 'used',
                'status' => 'active',
                'featured' => false,
                'urgent' => false,
                'approved_at' => now(),
                'location_city' => $city,
                'vehicle_year' => $year,
                'mileage_km' => $mileage,
                'fuel_type' => $fuelType,
                'transmission' => $transmission,
                'compatibility_years' => $registrationYear !== null ? [$registrationYear] : null,
                'dynamic_attributes' => $dynamic,
                'search_blob' => $searchBlob,
            ]);
            $listing->save();
            ListingMarketplaceIndexes::persistForListing($listing);

            $this->syncMedia($listing, (string) ($data['image_urls'] ?? ''));

            $processed++;
            if ($processed % 500 === 0) {
                $this->command?->info('BanglarChaka bikes CSV: '.$processed.' listings…');
            }
        }

        fclose($fh);
        $this->command?->info('BanglarChaka bikes CSV seed complete: '.$processed.' listings.');
        if ($processed === 0) {
            $this->command?->warn('BanglarChaka bikes CSV imported 0 rows from '.$path.'. Check ad_id/title columns.');
        }
    }

    private function resolveBikesCsvPath(): ?string
    {
        $candidates = [];
        foreach ([env('BANGLARCHAKA_BIKES_CSV_PATH'), env('BIKROY_BIKES_CSV_PATH')] as $envPath) {
            if (is_string($envPath) && trim($envPath) !== '') {
                $candidates[] = trim($envPath);
            }
        }
        $repoRoot = dirname(base_path());
        foreach (['banglarchaka_bikes_clean.csv', 'bikroy_bikes_clean.csv'] as $name) {
            $candidates[] = $repoRoot.DIRECTORY_SEPARATOR.$name;
            $candidates[] = base_path('..'.DIRECTORY_SEPARATOR.$name);
            $candidates[] = database_path('seeders'.DIRECTORY_SEPARATOR.'data'.DIRECTORY_SEPARATOR.$name);
        }

        foreach ($candidates as $raw) {
            $p = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $raw);
            if (is_readable($p)) {
                return $p;
            }
            $rp = @realpath($p);
            if ($rp !== false && is_readable($rp)) {
                return $rp;
            }
        }

        return null;
    }
}
