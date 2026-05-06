<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Listing;
use App\Support\ListingMarketplaceIndexes;
use Database\Seeders\Concerns\ImportsBanglarChakaCsvRows;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class BanglarChakaCarsCsvSeeder extends Seeder
{
    use ImportsBanglarChakaCsvRows;

    public function run(): void
    {
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }

        $path = $this->resolveCsvPath();
        if ($path === null) {
            throw new RuntimeException(
                'BanglarChaka CSV required: put banglarchaka_cars_clean.csv in the repo root (next to /backend), or backend/database/seeders/data/, or set BANGLARCHAKA_CSV_PATH in .env (see .env.example for alternate paths).'
            );
        }

        $usedCars = Category::query()->where('slug', 'used-cars')->first();
        if (! $usedCars) {
            throw new RuntimeException('Category used-cars missing — run CategorySeeder before BanglarChakaCarsCsvSeeder.');
        }

        $usedBikes = Category::query()->where('slug', 'used-bikes')->first();

        $limitRaw = env('BANGLARCHAKA_CSV_LIMIT');
        if ($limitRaw === null || $limitRaw === '') {
            $limitRaw = env('BIKROY_CSV_LIMIT');
        }
        $limit = $limitRaw !== null && $limitRaw !== '' ? (int) $limitRaw : null;
        if ($limit !== null && $limit <= 0) {
            $limit = null;
        }

        $fh = fopen($path, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Cannot open BanglarChaka vehicles CSV for reading: '.$path);
        }

        $header = fgetcsv($fh);
        if ($header === false) {
            fclose($fh);
            throw new RuntimeException('BanglarChaka CSV has no header row: '.$path);
        }

        $header = array_map(function ($cell): mixed {
            if (! is_string($cell)) {
                return $cell;
            }
            $t = trim($cell);

            return preg_replace('/^\xEF\xBB\xBF/', '', $t) ?? $t;
        }, $header);

        $processed = 0;
        $bikeRows = 0;
        $skippedBikeRows = 0;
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

            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '') {
                continue;
            }

            $isBike = $this->banglarChakaCsvRowIsBike($data);
            if ($isBike && ! $usedBikes) {
                $skippedBikeRows++;

                continue;
            }

            $slug = $isBike ? 'banglarchaka-bike-'.$adId : 'banglarchaka-'.$adId;

            $sellerUserId = $this->resolveSellerUserId($data);
            $brandId = $isBike
                ? $this->resolveBikeBrandId((string) ($data['brand'] ?? ''))
                : $this->resolveCarBrandId($data['brand'] ?? '');
            $vehicleModelId = $this->resolveVehicleModelId($brandId, $data['model'] ?? '');

            $price = $this->parseDecimal($data['price_number'] ?? null);
            $year = $this->parseYear($data['model_year'] ?? null);
            $mileage = $this->parseKm($data['kilometers_run'] ?? $data['property_kilometers_run'] ?? '');
            $fuelRaw = (string) ($data['fuel_type'] ?? $data['property_fuel_type'] ?? '');
            $condition = $this->normalizeCarCondition((string) ($data['condition'] ?? $data['property_condition'] ?? ''));
            $transmission = $this->normalizeTransmission((string) ($data['transmission'] ?? $data['property_transmission'] ?? ''));
            $fuelType = $this->primaryFuel($fuelRaw);
            $city = trim((string) ($data['location'] ?? $data['property_location'] ?? ''));
            $city = $city !== '' ? $city : null;

            $description = trim((string) ($data['description'] ?? ''));
            if ($description === '') {
                $description = $title.' — imported from BanglarChaka '.($isBike ? 'bikes' : 'cars').' dataset.';
            }

            $registrationYear = $this->parseYear($data['registration_year'] ?? $data['property_registration_year'] ?? null);

            $dynamic = [
                'source' => 'banglarchaka_cars_clean.csv',
                'source_ad_id' => $adId,
                'trim_edition' => $this->nz($data['trim_edition'] ?? null),
                'body_type' => $this->nz($data['body_type'] ?? $data['property_body_type'] ?? null),
                'engine_capacity' => $this->nz($data['engine_capacity'] ?? $data['property_engine_capacity'] ?? null),
                'fuel_types_raw' => $fuelRaw !== '' ? $fuelRaw : null,
                'seller_type' => $this->nz($data['seller_type'] ?? null),
                'posted_time' => $this->nz($data['posted_time'] ?? null),
                'category_raw' => $this->nz($data['category'] ?? null),
                'import_slot' => $isBike ? 'used_bike' : 'used_car',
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
                'category_id' => $isBike ? $usedBikes->id : $usedCars->id,
                'brand_id' => $brandId,
                'vehicle_model_id' => $vehicleModelId,
                'listing_type' => $isBike ? 'used_bike' : 'used_car',
                'title' => $title,
                'description' => $description,
                'price' => $price,
                'currency' => 'BDT',
                'condition' => $condition,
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
            if ($isBike) {
                $bikeRows++;
            }
            if ($processed % 500 === 0) {
                $this->command?->info('BanglarChaka vehicles CSV: '.$processed.' listings…');
            }
        }

        fclose($fh);
        $carRows = $processed - $bikeRows;
        $this->command?->info(
            'BanglarChaka vehicles CSV seed complete: '.$processed.' listings ('.$carRows.' used cars, '.$bikeRows.' used bikes).'
        );
        if ($skippedBikeRows > 0) {
            $this->command?->warn(
                'Skipped '.$skippedBikeRows.' motorcycle/scooter rows (category used-bikes missing — run CategorySeeder).'
            );
        }
        if ($processed === 0) {
            throw new RuntimeException(
                'BanglarChaka CSV imported 0 listings from '.$path.'. Expected rows with ad_id and title; check the file or BANGLARCHAKA_CSV_LIMIT.'
            );
        }
    }

    private function resolveCsvPath(): ?string
    {
        $candidates = [];
        foreach ([env('BANGLARCHAKA_CSV_PATH'), env('BIKROY_CSV_PATH')] as $envPath) {
            if (is_string($envPath) && trim($envPath) !== '') {
                $candidates[] = trim($envPath);
            }
        }
        $repoRoot = dirname(base_path());
        foreach (['banglarchaka_cars_clean.csv', 'bikroy_cars_clean.csv'] as $name) {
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

    private function normalizeCarCondition(string $raw): string
    {
        $t = strtolower(trim($raw));

        return match ($t) {
            'used' => 'used',
            'reconditioned' => 'reconditioned',
            'new' => 'new',
            default => $t !== '' ? $t : 'used',
        };
    }

    private function resolveCarBrandId(string $name): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }

        $slug = Str::slug($name);
        if ($slug === '') {
            return null;
        }

        if (isset($this->brandIdsBySlug[$slug])) {
            return $this->brandIdsBySlug[$slug];
        }

        $brand = Brand::query()->updateOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'vehicle_class' => 'car']
        );

        $this->brandIdsBySlug[$slug] = $brand->id;

        return $brand->id;
    }
}
