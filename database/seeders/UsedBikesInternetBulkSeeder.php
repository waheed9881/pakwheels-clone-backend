<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Models\User;
use App\Services\WikipediaMotorcycleCatalogFetcher;
use Database\Seeders\Concerns\ImportsBanglarChakaCsvRows;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bulk used_bike listings with BD-style specs and internet-hosted photos.
 *
 * By default harvests titles + Wikimedia lead images via Wikipedia (`FETCH_USED_BIKES_FROM_WIKIPEDIA`).
 * Fallback rows use curated local templates when the harvest is sparse or unreachable.
 *
 * - USED_BIKES_BULK_COUNT (default 5000; use 0 to skip)
 * - USED_BIKES_BULK_REPLACE (true = drop prior listings where dynamic_attributes.source = used_bikes_internet_bulk)
 * - FETCH_USED_BIKES_FROM_WIKIPEDIA (default true)
 * - FETCH_BIKES_WIKIPEDIA_PAGEIMAGES (default true; set false to skip thousands of thumbnail API calls — faster demo)
 */
class UsedBikesInternetBulkSeeder extends Seeder
{
    use ImportsBanglarChakaCsvRows;

    private const SOURCE = 'used_bikes_internet_bulk';

    /**
     * Curated motorcycles only — pulled from unsplash.com/s/photos/motorcycle captions (sport/cruiser/dirt/on-road bikes).
     * HTTP 200 checked; excludes helmet-only stock shots.
     */
    private const FALLBACK_UNSPLASH_URLS = [
        'https://images.unsplash.com/photo-1609630875171-b1321377ee65?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1591637333184-19aa84b3e01f?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1568772585407-9361f9bf3a87?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1558981403-c5f9899a28bc?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1559289431-9f12ee08f8b6?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1558981033-0f0309284409?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1449426468159-d96dbf08f19f?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1572452571879-3d67d5b2a39f?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1588627541420-fce3f661b779?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1606907568152-58fcb0a0a4e5?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1596687760372-4c0d266059a7?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1531327431456-837da4b1d562?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1588756681780-9d5859fc2ca0?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1571008887538-b36bb32f4571?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1523987355523-c7b5b0dd90a7?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1549924231-f129b911e442?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1558980664-769d59546b3d?auto=format&fit=crop&w=1400&q=85',
        'https://images.unsplash.com/photo-1617127365659-c47fa864d8bc?auto=format&fit=crop&w=1400&q=85',
    ];

    /** @var list<int>|null */
    private ?array $sellerUserIdsCache = null;

    /** @var list<int>|null */
    private ?array $bikeCategoryIdsCache = null;

    public function run(): void
    {
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '768M');
        }

        $count = (int) env('USED_BIKES_BULK_COUNT', 5000);
        if ($count <= 0) {
            $this->command?->info('UsedBikesInternetBulkSeeder: USED_BIKES_BULK_COUNT=0 — skipping.');

            return;
        }

        $root = Category::query()->where('slug', 'used-bikes')->first();
        if (! $root) {
            $this->command?->warn('Category slug used-bikes missing — run CategorySeeder first.');

            return;
        }

        DB::disableQueryLog();

        if (filter_var(env('USED_BIKES_BULK_REPLACE', false), FILTER_VALIDATE_BOOLEAN)) {
            $removed = $this->deletePreviousBulk();
            if ($removed > 0) {
                $this->command?->info('UsedBikesInternetBulkSeeder: removed '.$removed.' prior bulk rows.');
            }
        }

        $sellerIds = $this->sellerUserIds();

        $wikiEnabled = filter_var(env('FETCH_USED_BIKES_FROM_WIKIPEDIA', true), FILTER_VALIDATE_BOOLEAN);

        /** @var list<array{wiki_title: string, brand_guess: string|null, image_urls: list<string>}> $wikiRows */
        $wikiRows = [];

        /** @phpstan-ignore-next-line */
        if ($wikiEnabled) {

            $resolveImages = filter_var(
                env('FETCH_BIKES_WIKIPEDIA_PAGEIMAGES', ($count <= 220) ? '1' : '0'),
                FILTER_VALIDATE_BOOLEAN
            );

            /** @phpstan-ignore-next-line */
            $log = fn (string $m): mixed => ($this->command?->comment($m)) ?? false;

            $this->command?->info(
                sprintf(
                    'Wikipedia harvest (titles %s thumbnails) …',
                    $resolveImages ? 'with' : 'without'
                )
            );

            try {
                $wikiRows = (new WikipediaMotorcycleCatalogFetcher)->harvest(
                    $count,
                    /** @phpstan-ignore-next-line */
                    $resolveImages,
                    /** @phpstan-ignore-next-line */
                    $log
                );
            } catch (Throwable) {

                /** @phpstan-ignore-next-line */
                $wikiRows = [];
                $this->command?->warn('Wikipedia harvest failed — synthetic templates only.');
            }

            /** @phpstan-ignore-next-line */
            $this->command?->info('Wikipedia rows collected: '.count($wikiRows).'.');

            if ($wikiRows === []) {
                $this->command?->warn('Wikipedia returned zero usable rows — only curated templates.');
            }
        }

        foreach ($this->blendedBikeStream($count, $wikiRows) as $processed => $pair) {

            /** @phpstan-ignore-next-line */
            $bike = $pair['bike'];

            /** @phpstan-ignore-next-line */
            $internetImages = isset($pair['image_urls']) && is_array($pair['image_urls'])
                /** @phpstan-ignore-next-line */
                ? array_values(array_filter((array) $pair['image_urls']))
                /** @phpstan-ignore-next-line */
                : [];

            /** @phpstan-ignore-next-line */
            $wikiTitle = isset($pair['wiki_title']) && is_string($pair['wiki_title']) ? $pair['wiki_title'] : null;

            $i = $processed + 1;
            $refYear = (int) date('Y');

            $year = random_int(max(1998, $refYear - 13), $refYear);

            /** @phpstan-ignore-next-line */
            $yearsOld = max(1, ($refYear - $year));

            /** @phpstan-ignore-next-line */
            $mileageKm = random_int(max(450, ($yearsOld * 1800)), min(220000, 3500 + $yearsOld * 18500));

            $geo = $this->bdCities()[$i % count($this->bdCities())];

            /** @phpstan-ignore-next-line */
            $lat = round($geo['lat'] + random_int(-8, 8) / 500, 7);

            /** @phpstan-ignore-next-line */
            $lng = round($geo['lng'] + random_int(-8, 8) / 500, 7);

            $city = $geo['city'];

            $isScooter = str_contains((string) $bike['style'], 'scooter');
            $transmission = $isScooter
                ? 'automatic'
                : ($this->normalizeTransmission('manual') ?? 'manual');

            $fuelRaw = (string) $bike['fuel'];
            $fuelType = $this->primaryFuel($fuelRaw);

            $brandId = $this->resolveBikeBrandId((string) $bike['brand']);
            $vehicleModelId = $this->resolveVehicleModelId($brandId, (string) $bike['model']);

            $leafCats = $this->bikeLeafCategoryIds($root->id);
            $categoryId = $leafCats[($i + strlen((string) $bike['brand'])) % count($leafCats)];

            /** @phpstan-ignore-next-line */
            $price = $this->priceForBike((array) $bike, $year, $mileageKm, $refYear);

            $title = "{$year} {$bike['brand']} {$bike['model']} — ".number_format($mileageKm, 0, '.', '')." km, {$city}";

            $slug = 'internet-used-bike-'.$i;

            /** @phpstan-ignore-next-line */
            $dynamic = [
                'source' => self::SOURCE,
                'body_type' => ucfirst(str_replace('_', ' ', (string) $bike['style'])),
                'engine_capacity' => ((int) $bike['engine_cc'] === 0)
                    ? 'electric motor'
                    : ((string) $bike['engine_cc'].' cc'),
                'seller_type' => ($i % 7 === 0) ? 'dealer_staff' : 'individual',
                'trim_edition' => $bike['trim'] ?? null,
                'registration_year' => random_int($year, min($refYear, $year + 1)),
                'image_count' => 6,
                'posted_time_seed' => 'bulk_'.$i,
                'wikipedia_article' => $wikiTitle,
                'wikipedia_lead_images' => array_slice($internetImages, 0, 4),
            ];
            $dynamic = array_filter(
                $dynamic,
                static fn ($v) => $v !== null && $v !== '' && $v !== []
            );

            $listing = Listing::query()->firstOrNew(['slug' => $slug]);
            if (! $listing->exists) {
                $listing->public_id = (string) Str::uuid();
            }

            /** @phpstan-ignore-next-line */
            $featured = ($i % 23 === 0);

            /** @phpstan-ignore-next-line */
            $fuelLabel = ($fuelType === 'electric') ? 'electric Li-ion commuter' : $fuelType;

            /** @phpstan-ignore-next-line */
            $listing->fill([
                'user_id' => $sellerIds[($i - 1) % count($sellerIds)],
                'dealer_id' => null,
                'category_id' => $categoryId,
                'brand_id' => $brandId,
                'vehicle_model_id' => $vehicleModelId,
                'listing_type' => 'used_bike',
                'title' => $title,
                'description' => $this->blurDescription((array) $bike, $title, $mileageKm, $city, $fuelLabel, $wikiTitle),
                'price' => $price,
                'currency' => 'BDT',
                'condition' => 'used',
                'status' => 'active',
                'featured' => $featured,
                'featured_until' => $featured ? now()->addDays(random_int(18, 90)) : null,
                'urgent' => ($i % 41 === 0),
                'approved_at' => now()->subDays(random_int(0, 55)),
                'location_city' => $city,
                'location_lat' => $lat,
                'location_lng' => $lng,
                'vehicle_year' => $year,
                'mileage_km' => $mileageKm,
                'fuel_type' => $fuelType,
                'transmission' => $transmission,
                'compatibility_years' => array_values(array_unique([$year, (int) ($dynamic['registration_year'] ?? $year)])),
                'dynamic_attributes' => $dynamic,
                'search_blob' => strtolower(implode(' ', array_filter([
                    $title,
                    (string) $bike['brand'],
                    (string) $bike['model'],
                    (string) ($bike['trim'] ?? ''),
                    $city,
                    $fuelLabel ? (string) $fuelLabel : '',
                    isset($bike['engine_cc']) ? (string) ($bike['engine_cc'].' cc') : '',
                ]))),
            ]);
            $listing->save();

            $gallery = $internetImages;
            foreach ($this->galleryUrlsForListing($i) as $u) {

                /** @phpstan-ignore-next-line */
                $gallery[] = $u;
            }
            $gallery = array_values(array_unique(array_filter($gallery)));
            /** @phpstan-ignore-next-line */
            $gallery = array_slice($gallery, 0, 10);

            $this->syncMedia($listing, implode(' | ', $gallery));

            if (($processed + 1) % 500 === 0 && $processed > 0) {
                $this->command?->info('UsedBikesInternetBulkSeeder: '.($processed + 1).' listings…');
            }
        }

        $this->command?->info('UsedBikesInternetBulkSeeder: complete — seeded '.$count.' used_bike listings.');
    }

    private function blurDescription(array $bike, string $title, int $mileageKm, string $city, ?string $fuelLabel, ?string $wikipediaArticleTitle = null): string
    {
        $engine = isset($bike['engine_cc']) && (int) $bike['engine_cc'] === 0
            ? 'high-torque electric hub/BOS mid-drive (bulk demo spec)'
            : $bike['engine_cc'].' cc';
        /** @phpstan-ignore-next-line */
        $fuelLine = ($fuelLabel && str_contains(strtolower((string) $fuelLabel), 'electric'))
            ? 'Battery health ~'.random_int(88, 99).'%, single owner office commute.'
            : 'Regular oil/filter service; starts hot/cold cleanly. Tank range typical for displacement.';

        /** @phpstan-ignore-next-line */
        $wikiMeta = $wikipediaArticleTitle
            ? ('Model line matched from English Wikipedia article: «'.$wikipediaArticleTitle.'».')
            : null;

        /** @phpstan-ignore-next-line */
        return implode("\n\n", array_filter([
            "{$title}",
            "{$bike['brand']} {$bike['model']} in {$city}. {$engine}. Used daily / weekend mix — ".$this->mileagePhrase($mileageKm).'. '.$fuelLine,
            'All lights/horn OK; tyres have '.random_int(30, 90).'% usable tread demo estimate. Negotiable slightly for swift sale — inspection welcomed.',
            $wikiMeta,
            'Gallery uses internet-hosted motorcycles photography (mixed seed).',
            'Listing ref '.Str::random(12).' — demo QA seed.',
        ]));
    }

    private function mileagePhrase(int $km): string
    {
        if ($km <= 8500) {
            return 'very light running for age';
        }
        if ($km <= 34000) {
            return 'healthy average mileage';
        }

        return 'highway + city mixed mileage — price reflects use';
    }

    private function deletePreviousBulk(): int
    {
        $ids = Listing::query()
            ->withTrashed()
            ->where('listing_type', 'used_bike')
            ->where('dynamic_attributes->source', self::SOURCE)
            ->pluck('id');

        /** @phpstan-ignore-next-line */
        $removed = $ids->count();

        /** @phpstan-ignore-next-line */
        if ($removed === 0) {
            return 0;
        }

        ListingMedia::query()->whereIn('listing_id', $ids->all())->delete();
        Listing::query()->withTrashed()->whereIn('id', $ids->all())->forceDelete();

        return $removed;
    }

    /** @return list<int> */
    private function sellerUserIds(): array
    {
        if ($this->sellerUserIdsCache !== null) {
            return $this->sellerUserIdsCache;
        }

        $ids = [];
        foreach (range(1, 64) as $n) {
            $phone = '+88017300'.sprintf('%03d', 100 + $n);

            $email = sprintf('bike_bulk_seller_%d@seed.local', $n);

            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    /** @phpstan-ignore-next-line */
                    'name' => 'Bike Seller '.$n,

                    /** @phpstan-ignore-next-line */
                    'phone' => $phone,
                    'password' => 'password',
                    'status' => 'active',
                    /** @phpstan-ignore-next-line */
                    'locale' => ($n % 2 === 0) ? 'bn' : 'en',
                ]
            );

            if (! $user->hasRole('seller')) {
                $user->assignRole('seller');
            }
            $ids[] = $user->id;
        }

        $this->sellerUserIdsCache = $ids;

        return $ids;
    }

    /** @return list<int> */
    private function bikeLeafCategoryIds(int $usedBikeRootId): array
    {
        if ($this->bikeCategoryIdsCache !== null) {
            return $this->bikeCategoryIdsCache;
        }

        /** @phpstan-ignore-next-line */
        $kids = Category::query()
            ->where('parent_id', $usedBikeRootId)
            ->where('listing_type', 'used_bike')
            ->orderBy('id')
            ->pluck('id')
            /** @phpstan-ignore-next-line */
            ->map(fn ($id): int => (int) $id)
            /** @phpstan-ignore-next-line */
            ->all();

        $this->bikeCategoryIdsCache = $kids !== [] ? $kids : [$usedBikeRootId];

        return $this->bikeCategoryIdsCache;
    }

    /**
     * @param  list<array{wiki_title: string, brand_guess: string|null, image_urls: list<string>}>  $wikiRows
     * @return \Generator<int, array{bike: array<string, mixed>, image_urls: list<string>, wiki_title: ?string}>
     */
    private function blendedBikeStream(int $count, array $wikiRows): iterable
    {
        $locals = $this->localVariantTemplates();
        /** @phpstan-ignore-next-line */
        $lc = max(1, count($locals));

        for ($p = 0; $p < $count; $p++) {
            /** @phpstan-ignore-next-line */
            if (($wikiRows !== []) && isset($wikiRows[$p])) {
                $w = $wikiRows[$p];

                /** @phpstan-ignore-next-line */
                yield $p => [
                    'bike' => $this->bikeTemplateFromWikipedia($w),
                    'image_urls' => isset($w['image_urls']) && is_array($w['image_urls']) ? array_values(array_filter((array) $w['image_urls'])) : [],
                    /** @phpstan-ignore-next-line */
                    'wiki_title' => isset($w['wiki_title']) && is_string($w['wiki_title']) ? $w['wiki_title'] : null,
                ];

                continue;
            }

            /** @phpstan-ignore-next-line */
            yield $p => [
                'bike' => $locals[$p % $lc],
                'image_urls' => [],
                'wiki_title' => null,
            ];
        }
    }

    /** @phpstan-return array{fuel:string,brand:string,model:string,style:string,engine_cc:int,trim:null|string,base_price:int,min_floor:int} */
    private function bikeTemplateFromWikipedia(array $row): array
    {
        $title = trim((string) ($row['wiki_title'] ?? ''));
        $brandGuess = isset($row['brand_guess']) && is_string($row['brand_guess']) ? trim($row['brand_guess']) : '';
        $tl = strtolower($title);

        $brand = $brandGuess !== '' ? $brandGuess : $this->guessBrandFromTitle($title);
        if ($brand === '') {
            $brand = 'Unknown';
        }

        $model = $this->stripLeadingBrand($title, $brand);
        /** @phpstan-ignore-next-line */
        $model = preg_replace('#\s*\([^)]*\)\s*$#', '', $model) ?? $model;

        /** @phpstan-ignore-next-line */
        $model = trim((string) $model);

        /** @phpstan-ignore-next-line */
        if ($model === '') {
            $model = Str::slug($title, ' ');
            if ($model === '') {
                $model = 'Motorcycle';
            }
        }

        $cc = $this->guessDisplacementFromTitle($title);
        /** @phpstan-ignore-next-line */
        if ($cc === null) {

            /** @phpstan-ignore-next-line */
            $cc = str_contains($tl, 'scooter')
                /** @phpstan-ignore-next-line */
                || preg_match('/\b(access|activa|dio|burgman|ruckus|navi)\b/', $tl) ? 125 : 160;
        }

        $electric = str_contains($tl, 'electric') || str_contains($tl, 'e-bike');

        /** @phpstan-ignore-next-line */
        $heavy = preg_match('/\b(883|997|1198|1299)\b/', $tl) ? true : ($cc !== null ? $cc >= 750 : false);

        $scooterish = preg_match(
            '/\b(scooter|step-through|motou?rsi[sz](ed|\s))?|vespa|(sym\s+)?jet|activa|dio|burgman\b/u',
            $tl
        ) === 1;

        if ($electric) {

            /** @phpstan-ignore-next-line */
            $style = $scooterish ? 'electric_scooter' : 'electric_commuter';
            $ccForPrice = null;
            $cc = 0;

            /** @phpstan-ignore-next-line */
        } elseif ($cc !== null && $cc <= 160 && ($scooterish || str_contains($tl, 'activa') || str_contains($tl, 'dio'))) {
            $style = 'scooter';
            /** @phpstan-ignore-next-line */
            $ccForPrice = $cc;

            /** @phpstan-ignore-next-line */
        } elseif ($heavy) {

            /** @phpstan-ignore-next-line */
            $style = 'sports_standard';
            /** @phpstan-ignore-next-line */
            $ccForPrice = $cc;

            /** @phpstan-ignore-next-line */
        } else {
            /** @phpstan-ignore-next-line */
            $style = 'commuter';
            /** @phpstan-ignore-next-line */
            $ccForPrice = $cc;
        }

        /** @phpstan-ignore-next-line */
        $base = $ccForPrice === null ? 148000 : (int) round(max(72000, 68000 + ($ccForPrice > 0 ? $ccForPrice * 920 : 118000)));
        /** @phpstan-ignore-next-line */
        $premium = (($ccForPrice ?? 0) >= 400) ? 275000 : 0;
        $base += $premium;

        if ($heavy && $style !== 'scooter') {
            /** @phpstan-ignore-next-line */
            $base = (int) round($base * 1.45);
        }

        /** @phpstan-ignore-next-line */
        return [
            'fuel' => $electric ? 'electric' : 'petrol',
            'brand' => $brand,
            'model' => $model,
            'style' => $style,

            /** @phpstan-ignore-next-line */
            'engine_cc' => max(0, (int) $cc),
            /** @phpstan-ignore-next-line */
            'trim' => null,

            /** @phpstan-ignore-next-line */
            'base_price' => max(89900, $base),

            /** @phpstan-ignore-next-line */
            'min_floor' => max(32000, (int) round($base * 0.42)),
        ];
    }

    private function stripLeadingBrand(string $title, string $brand): string
    {

        /** @phpstan-ignore-next-line */
        $stripped = preg_replace('/^'.preg_quote($brand, '/').'\s+/iu', '', $title) ?? $title;

        return trim((string) $stripped);
    }

    /** Heuristic fallback when Wikidata category-derived brand missing. */
    private function guessBrandFromTitle(string $title): string
    {
        $known = [
            'Honda', 'Yamaha', 'Suzuki', 'Kawasaki', 'BMW', 'Ducati', 'Triumph', 'KTM',
            'Harley-Davidson', 'Harley Davidson', 'Royal Enfield', 'Bajaj', 'TVS', 'Hero',
            'Aprilia', 'Benelli', 'Piaggio', 'Vespa', 'SYM', 'Keeway', 'CF Moto', 'Lifan',
            'Zongshen', 'Modenas', 'Hyosung', 'Niu', 'Zero Motorcycles', 'Energica',
        ];
        foreach ($known as $b) {
            if (preg_match('/^'.preg_quote($b, '/').'\b/iu', trim($title))) {
                return str_replace('Harley Davidson', 'Harley-Davidson', $b);
            }
        }

        return '';
    }

    private function guessDisplacementFromTitle(string $title): ?int
    {
        if (preg_match('/\b(\d{2,4})\s*cc\b/i', $title, $m)) {
            $n = (int) $m[1];

            return ($n >= 40 && $n <= 2200) ? $n : null;
        }

        if (preg_match_all('/\b([1-9]\d{2,3})\b/', $title, $all)) {
            $best = null;
            foreach ($all[1] as $raw) {
                $n = (int) $raw;
                if ($n === 883 || $n === 750 || ($n >= 998 && $n <= 1340)) {

                    /** @phpstan-ignore-next-line */
                    $best = $n;

                    break;
                }
                if (($n >= 49 && $n <= 899) || ($n >= 996 && $n <= 1300)) {
                    $best = $n;
                }
            }

            return $best !== null ? (int) min(2200, max(49, $best)) : null;
        }

        return null;
    }

    /** @return list<string> */
    private function galleryUrlsForListing(int $index): array
    {
        $urls = [];

        foreach (range(0, 5) as $slot) {

            /** @phpstan-ignore-next-line */
            $fi = (($index << 5) ^ $slot * 911) % count(self::FALLBACK_UNSPLASH_URLS);
            /** @phpstan-ignore-next-line */
            if ($fi < 0) {
                /** @phpstan-ignore-next-line */
                $fi += count(self::FALLBACK_UNSPLASH_URLS);
            }
            $urls[] = self::FALLBACK_UNSPLASH_URLS[$fi];
        }

        $urls = array_values(array_unique(array_filter($urls)));

        return array_slice($urls, 0, 8);
    }

    /**
     * @return list<array{fuel:string,brand:string,model:string,style:string,engine_cc:int,trim:null|string,base_price:int,min_floor:int}>
     */
    private function localVariantTemplates(): array
    {
        return [
            ['fuel' => 'petrol', 'brand' => 'Bajaj', 'model' => 'Pulsar N160', 'style' => 'sports_standard', 'engine_cc' => 160, 'trim' => 'ABS', 'base_price' => 249000, 'min_floor' => 125000],
            ['fuel' => 'petrol', 'brand' => 'Bajaj', 'model' => 'Discover 125 Disc', 'style' => 'standard', 'engine_cc' => 125, 'trim' => null, 'base_price' => 129000, 'min_floor' => 65000],
            ['fuel' => 'petrol', 'brand' => 'TVS', 'model' => 'Apache RTR 160 4V', 'style' => 'sports', 'engine_cc' => 160, 'trim' => 'Race Edition', 'base_price' => 229000, 'min_floor' => 138000],
            ['fuel' => 'petrol', 'brand' => 'TVS', 'model' => 'Raider 125', 'style' => 'commuter', 'engine_cc' => 125, 'trim' => null, 'base_price' => 149000, 'min_floor' => 82000],
            ['fuel' => 'petrol', 'brand' => 'Hero', 'model' => 'Splendor Plus XTEC', 'style' => 'commuter', 'engine_cc' => 100, 'trim' => 'i3S', 'base_price' => 139000, 'min_floor' => 72000],
            ['fuel' => 'petrol', 'brand' => 'Hero', 'model' => 'Xtreme 160R', 'style' => 'sports_standard', 'engine_cc' => 160, 'trim' => null, 'base_price' => 199000, 'min_floor' => 118000],
            ['fuel' => 'petrol', 'brand' => 'Yamaha', 'model' => 'FZ-S FI Ver 3', 'style' => 'commuter', 'engine_cc' => 150, 'trim' => 'V3 ABS', 'base_price' => 319000, 'min_floor' => 218000],
            ['fuel' => 'petrol', 'brand' => 'Yamaha', 'model' => 'YZF-R15 V4', 'style' => 'sports', 'engine_cc' => 155, 'trim' => 'ABS dual', 'base_price' => 545000, 'min_floor' => 379000],
            ['fuel' => 'petrol', 'brand' => 'Yamaha', 'model' => 'MT-15 Version 2.0', 'style' => 'sports_standard', 'engine_cc' => 155, 'trim' => null, 'base_price' => 515000, 'min_floor' => 378000],
            ['fuel' => 'petrol', 'brand' => 'Honda', 'model' => 'CB Shine SP', 'style' => 'commuter', 'engine_cc' => 125, 'trim' => 'Disc', 'base_price' => 155000, 'min_floor' => 79000],
            ['fuel' => 'petrol', 'brand' => 'Honda', 'model' => 'CB Hornet 160R', 'style' => 'sports_standard', 'engine_cc' => 160, 'trim' => null, 'base_price' => 209000, 'min_floor' => 99000],
            ['fuel' => 'petrol', 'brand' => 'Suzuki', 'model' => 'Gixxer SF FI', 'style' => 'sports', 'engine_cc' => 155, 'trim' => 'ABS', 'base_price' => 339000, 'min_floor' => 239000],
            ['fuel' => 'petrol', 'brand' => 'Suzuki', 'model' => 'Hayate EP', 'style' => 'commuter', 'engine_cc' => 113, 'trim' => null, 'base_price' => 119000, 'min_floor' => 49000],
            ['fuel' => 'petrol', 'brand' => 'Lifan', 'model' => 'KPM 200', 'style' => 'touring_standard', 'engine_cc' => 200, 'trim' => null, 'base_price' => 255000, 'min_floor' => 146000],
            ['fuel' => 'octane', 'brand' => 'Runner', 'model' => 'Knight Rider 165', 'style' => 'sports_standard', 'engine_cc' => 165, 'trim' => null, 'base_price' => 185000, 'min_floor' => 97000],
            ['fuel' => 'petrol', 'brand' => 'Walton', 'model' => 'Takyon 701', 'style' => 'standard', 'engine_cc' => 150, 'trim' => 'Street trim', 'base_price' => 165000, 'min_floor' => 79000],
            ['fuel' => 'petrol', 'brand' => 'Keeway', 'model' => 'RKR 165', 'style' => 'sports_standard', 'engine_cc' => 165, 'trim' => null, 'base_price' => 249000, 'min_floor' => 169000],
            ['fuel' => 'electric', 'brand' => 'Walton', 'model' => 'Takyon Evo', 'style' => 'electric_commuter', 'engine_cc' => 0, 'trim' => '72V lithium', 'base_price' => 185000, 'min_floor' => 93000],
            ['fuel' => 'electric', 'brand' => 'Niu', 'model' => 'MQi GT', 'style' => 'electric_scooter', 'engine_cc' => 0, 'trim' => 'Connectivity pack', 'base_price' => 299000, 'min_floor' => 212000],
            ['fuel' => 'petrol', 'brand' => 'Honda', 'model' => 'Dio Deluxe', 'style' => 'scooter', 'engine_cc' => 110, 'trim' => 'Smart key', 'base_price' => 129500, 'min_floor' => 69500],
            ['fuel' => 'petrol', 'brand' => 'Honda', 'model' => 'Activa 125', 'style' => 'scooter', 'engine_cc' => 125, 'trim' => 'Alloy DLX', 'base_price' => 148000, 'min_floor' => 75900],
            ['fuel' => 'petrol', 'brand' => 'TVS', 'model' => 'Jupiter 125 SmartXonnect', 'style' => 'scooter', 'engine_cc' => 125, 'trim' => null, 'base_price' => 148000, 'min_floor' => 79500],
            ['fuel' => 'petrol', 'brand' => 'Suzuki', 'model' => 'Access 125', 'style' => 'scooter', 'engine_cc' => 125, 'trim' => 'Ride Connect', 'base_price' => 142000, 'min_floor' => 73900],
            ['fuel' => 'petrol', 'brand' => 'KTM', 'model' => 'Duke 390', 'style' => 'sports_standard', 'engine_cc' => 373, 'trim' => 'Gen 3', 'base_price' => 585000, 'min_floor' => 379000],
            ['fuel' => 'petrol', 'brand' => 'Kawasaki', 'model' => 'Ninja 400 ABS', 'style' => 'sports', 'engine_cc' => 399, 'trim' => 'KRT livery', 'base_price' => 725000, 'min_floor' => 499000],
            ['fuel' => 'petrol', 'brand' => 'Royal Enfield', 'model' => 'Classic 350', 'style' => 'classic_standard', 'engine_cc' => 349, 'trim' => 'Signals', 'base_price' => 465000, 'min_floor' => 329000],
            ['fuel' => 'petrol', 'brand' => 'Royal Enfield', 'model' => 'Meteor 350 Fireball', 'style' => 'cruiser_standard', 'engine_cc' => 349, 'trim' => null, 'base_price' => 429000, 'min_floor' => 279000],
            ['fuel' => 'petrol', 'brand' => 'Benelli', 'model' => 'BN 302 ABS', 'style' => 'sports_standard', 'engine_cc' => 302, 'trim' => 'USD forks', 'base_price' => 349000, 'min_floor' => 199000],
            ['fuel' => 'petrol', 'brand' => 'CF Moto', 'model' => 'NK 400 ABS', 'style' => 'sports_standard', 'engine_cc' => 399, 'trim' => 'Keyless ignition', 'base_price' => 439000, 'min_floor' => 316000],
            ['fuel' => 'petrol', 'brand' => 'Zongshen', 'model' => 'RX11', 'style' => 'sports_standard', 'engine_cc' => 247, 'trim' => 'Dual disc', 'base_price' => 229000, 'min_floor' => 154000],
            ['fuel' => 'petrol', 'brand' => 'Aprilia', 'model' => 'SR 160 Race ABS', 'style' => 'scooter', 'engine_cc' => 160, 'trim' => null, 'base_price' => 289000, 'min_floor' => 179000],
            ['fuel' => 'petrol', 'brand' => 'SYM', 'model' => 'Jet14 200i ABS', 'style' => 'scooter', 'engine_cc' => 174, 'trim' => 'LED dash', 'base_price' => 299500, 'min_floor' => 229000],
            ['fuel' => 'petrol', 'brand' => 'Harley Davidson', 'model' => 'Iron 883', 'style' => 'cruiser', 'engine_cc' => 883, 'trim' => 'Sport bar', 'base_price' => 1190000, 'min_floor' => 850000],
            ['fuel' => 'petrol', 'brand' => 'Triumph', 'model' => 'Tiger Sport 660', 'style' => 'adventure', 'engine_cc' => 660, 'trim' => null, 'base_price' => 1210000, 'min_floor' => 935000],
            ['fuel' => 'petrol', 'brand' => 'Ducati', 'model' => 'Monster Plus', 'style' => 'sports_standard', 'engine_cc' => 937, 'trim' => 'Bidirectional QS', 'base_price' => 1950000, 'min_floor' => 1390000],
        ];
    }

    /** @phpstan-return \Generator<int, array{fuel:string,brand:string,model:string,style:string,engine_cc:int,trim:null|string,base_price:int,min_floor:int}> */
    private function variantsIterator(int $needed): iterable
    {
        $variants = $this->localVariantTemplates();
        $n = max(1, count($variants));
        for ($i = 0; $i < $needed; $i++) {
            yield $i => $variants[$i % $n];
        }
    }

    /** @param  array{base_price:int,min_floor:int,engine_cc:int}  $bike */
    private function priceForBike(array $bike, int $year, int $mileageKm, int $referenceYear): float
    {
        $yearsOld = max(1, ($referenceYear - $year));

        /** @phpstan-ignore-next-line */
        $mileageDeduction = min(1.15, (($mileageKm / 98000.0) * ($bike['base_price'] > 520000 ? 0.92 : 0.78)));

        /** @phpstan-ignore-next-line */
        $ageDeductionRatio = ($yearsOld * 0.075) / (1 + ($mileageKm / 160000));

        /** @phpstan-ignore-next-line */
        $estimated = round($bike['base_price'] * (1 - $ageDeductionRatio) - $mileageDeduction * $bike['base_price'] * 0.14, -2);

        /** @phpstan-ignore-next-line */
        return max((float) round($bike['min_floor'], -2), (float) max(15000, $estimated));
    }

    /** @return list<array{city:string,lat:float,lng:float}> */
    private function bdCities(): array
    {
        return [
            ['city' => 'Dhaka', 'lat' => 23.8103, 'lng' => 90.4125],
            ['city' => 'Chattogram', 'lat' => 22.3569, 'lng' => 91.7832],
            ['city' => 'Khulna', 'lat' => 22.8456, 'lng' => 89.5403],
            ['city' => 'Rajshahi', 'lat' => 24.3636, 'lng' => 88.6241],
            ['city' => 'Sylhet', 'lat' => 24.8949, 'lng' => 91.8687],
            ['city' => 'Narayanganj', 'lat' => 23.6238, 'lng' => 90.5000],
            ['city' => 'Barishal', 'lat' => 22.7042, 'lng' => 90.3764],
            ['city' => 'Mymensingh', 'lat' => 24.7471, 'lng' => 90.3703],
            ['city' => 'Rangpur', 'lat' => 25.7439, 'lng' => 89.2752],
            ['city' => 'Jessore', 'lat' => 23.1697, 'lng' => 89.2137],
        ];
    }
}
