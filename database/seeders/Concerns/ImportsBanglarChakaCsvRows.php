<?php

namespace Database\Seeders\Concerns;

use App\Models\Brand;
use App\Models\Listing;
use App\Models\ListingMedia;
use App\Models\User;
use App\Models\VehicleModel;
use Illuminate\Support\Str;

trait ImportsBanglarChakaCsvRows
{
    /** @var array<string, int> */
    private array $userIdsByPhone = [];

    /** @var array<string, int> */
    private array $brandIdsBySlug = [];

    /** @var array<string, int> */
    private array $vehicleModelIds = [];

    /**
     * @param  array<int, string|null>  $row
     * @param  array<int, string|null>  $header
     * @return array<int, string|null>|null
     */
    private function normalizeCsvRow(array $row, array $header): ?array
    {
        $h = count($header);
        $r = count($row);
        if ($h === 0) {
            return null;
        }
        if ($r === $h) {
            return $row;
        }
        $delta = abs($h - $r);
        if ($delta > 15) {
            return null;
        }
        if ($r < $h) {
            return array_pad($row, $h, '');
        }

        return array_slice($row, 0, $h);
    }

    private function nz(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $t = trim($v);

        return $t === '' ? null : $t;
    }

    private function parseDecimal(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if (is_numeric($raw)) {
            return round((float) $raw, 2);
        }

        return null;
    }

    private function parseYear(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $n = (int) round((float) $raw);

        return $n >= 1950 && $n <= 2035 ? $n : null;
    }

    private function parseKm(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }
        $s = preg_replace('/[^\d]/', '', (string) $raw);

        return ($s !== '' && $s !== '0') ? (int) $s : null;
    }

    private function normalizeTransmission(string $raw): ?string
    {
        $t = strtolower(trim($raw));

        return match ($t) {
            'automatic' => 'automatic',
            'manual' => 'manual',
            'cvt' => 'cvt',
            '' => null,
            default => $t,
        };
    }

    private function primaryFuel(string $raw): ?string
    {
        $raw = strtolower(trim($raw));
        if ($raw === '') {
            return null;
        }

        $map = [
            'octane' => 'petrol',
            'petrol' => 'petrol',
            'gasoline' => 'petrol',
            'diesel' => 'diesel',
            'hybrid' => 'hybrid',
            'electric' => 'electric',
            'cng' => 'cng',
            'lpg' => 'lpg',
        ];

        foreach (array_map('trim', explode(',', $raw)) as $part) {
            $part = strtolower(trim($part));
            if (isset($map[$part])) {
                return $map[$part];
            }
        }

        $first = strtolower(trim(explode(',', $raw)[0]));

        return $first !== '' ? $first : null;
    }

    private function normalizeBdPhone(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $raw);
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '880') && strlen($digits) >= 12) {
            return '+'.$digits;
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            return '+880'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '01')) {
            return '+88'.$digits;
        }

        if (strlen($digits) >= 10) {
            return '+880'.$digits;
        }

        return null;
    }

    /**
     * @param  array<string, string>  $data
     */
    private function resolveSellerUserId(array $data): int
    {
        $name = trim((string) ($data['seller_name'] ?? 'BanglarChaka Seller'));
        $phoneKey = $this->normalizeBdPhone($data['phone'] ?? null);
        $adId = trim((string) ($data['ad_id'] ?? ''));

        if ($phoneKey !== null && isset($this->userIdsByPhone[$phoneKey])) {
            return $this->userIdsByPhone[$phoneKey];
        }

        $email = $phoneKey
            ? 'banglarchaka_u_'.substr(hash('sha256', $phoneKey), 0, 24).'@import.local'
            : 'banglarchaka_ad_'.$adId.'@import.local';

        if ($phoneKey !== null) {
            $byPhone = User::query()->where('phone', $phoneKey)->first();
            if ($byPhone) {
                $attrs = [
                    'name' => $name !== '' ? $name : $byPhone->name,
                    'password' => 'password',
                    'status' => 'active',
                    'locale' => 'en',
                ];
                $prevEmail = (string) $byPhone->email;
                if (
                    $prevEmail !== $email
                    && (str_contains($prevEmail, '@import.local') || str_starts_with($prevEmail, 'bikroy_'))
                ) {
                    $attrs['email'] = $email;
                }
                $byPhone->fill($attrs);
                $byPhone->save();

                if (! $byPhone->hasRole('seller')) {
                    $byPhone->assignRole('seller');
                }

                $this->userIdsByPhone[$phoneKey] = $byPhone->id;

                return $byPhone->id;
            }
        }

        $user = User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : 'Seller',
                'phone' => $phoneKey,
                'password' => 'password',
                'status' => 'active',
                'locale' => 'en',
            ]
        );

        if (! $user->hasRole('seller')) {
            $user->assignRole('seller');
        }

        if ($phoneKey !== null) {
            $this->userIdsByPhone[$phoneKey] = $user->id;
        }

        return $user->id;
    }

    /**
     * Detect motorcycles / scooters in a marketplace CSV row (combined vehicles export).
     *
     * Bikroy-style dumps often leave `category` empty and use `/en/ad/...` URLs without `/motorcycles/`,
     * so we also use brand, title/model text, body_type, optional listing_type column, and engine cc hints.
     *
     * @param  array<string, string>  $data
     */
    private function banglarChakaCsvRowIsBike(array $data): bool
    {
        $lt = strtolower(trim((string) ($data['listing_type'] ?? $data['vehicle_type'] ?? $data['inventory_type'] ?? '')));
        if (in_array($lt, ['used_car', 'car', 'cars', 'four_wheeler', '4_wheeler'], true)) {
            return false;
        }
        if (in_array($lt, ['used_bike', 'bike', 'bikes', 'motorcycle', 'motorcycles', 'scooter', 'scooters', 'two_wheeler', '2_wheeler'], true)) {
            return true;
        }

        $cat = strtolower(trim(implode(' ', array_filter([
            (string) ($data['category'] ?? ''),
            (string) ($data['property_category'] ?? ''),
        ]))));

        $needles = [
            'motorcycle', 'motorcycles', 'motorbike', 'motorbikes', 'scooter', 'scooters', 'moped', 'mopeds',
            'sports bike', 'standard bike', 'electric bike', 'touring bike', 'dirt bike', 'dual sport',
            'used bikes', 'used bike', 'commuter bike', 'naked bike',
        ];
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($cat, $needle)) {
                return true;
            }
        }

        $url = strtolower((string) ($data['url'] ?? ''));
        foreach (['/motorcycles/', '/motorbikes/', '/scooters/', '/vehicles/bikes', '/en/ads/bikes', '/bn/ads/bikes'] as $fragment) {
            if ($fragment !== '' && str_contains($url, $fragment)) {
                return true;
            }
        }

        $titleBlob = strtolower(trim(implode(' ', array_filter([
            (string) ($data['title'] ?? ''),
            (string) ($data['model'] ?? ''),
            (string) ($data['trim_edition'] ?? ''),
        ]))));

        $bodyBlob = strtolower(trim(implode(' ', array_filter([
            (string) ($data['body_type'] ?? ''),
            (string) ($data['property_body_type'] ?? ''),
        ]))));

        foreach (['scooter', 'moped', 'chopper', 'dirt bike', 'sports bike', 'standard bike', 'commuter bike', 'electric bike', 'touring bike', 'dual sport', 'off-road', 'naked bike', 'motorcycle', 'motorbike'] as $n) {
            if ($n !== '' && str_contains($bodyBlob, $n)) {
                return true;
            }
        }
        if (str_contains($bodyBlob, 'cruiser') && ! str_contains($titleBlob, 'land cruiser')) {
            return true;
        }

        $brandNorm = strtolower(trim(preg_replace('/\s+/u', ' ', (string) ($data['brand'] ?? '')) ?? ''));

        $exactBikeBrands = [
            'bajaj', 'tvs', 'ktm', 'royal enfield', 'lifan', 'zongshen', 'yamaha', 'keeway', 'aprilia',
            'vespa', 'piaggio', 'kawasaki', 'triumph', 'ducati', 'harley-davidson', 'harley davidson',
            'um', 'sym', 'benelli', 'cfmoto', 'niu',
        ];
        foreach ($exactBikeBrands as $bb) {
            if ($brandNorm === $bb) {
                return true;
            }
        }
        if ($brandNorm === 'runner' || $brandNorm === 'walton') {
            return true;
        }
        if ($brandNorm === 'hero' || str_starts_with($brandNorm, 'hero ')) {
            return true;
        }

        if (str_starts_with($brandNorm, 'honda')) {
            if (preg_match('/\b(activa|dio|shine|hornet|unicorn|livo|dream|cb\s*\d{2,3}\b|cbr|grazia|navi|nav\d|click|pcx|adv\d|forza|aviator|xr\d|crf|msx|beat|vario|scoopy|airblade|blade|gold\s*wing|africa\s*twin|rebel|shadow|fury)\b/u', $titleBlob)) {
                return true;
            }
            $cc = $this->parseFirstEngineCc((string) (($data['engine_capacity'] ?? '').' '.($data['property_engine_capacity'] ?? '')));
            if ($cc !== null && $cc >= 49 && $cc <= 420) {
                return true;
            }
        }

        if (str_starts_with($brandNorm, 'suzuki')) {
            if (preg_match('/\b(gixxer|hayabusa|access|burgman|gsx|hayate|intruder|v-strom|vstrom|lets|heat|zeus|katana|boulevard|rm-z|dr-z|address)\b/u', $titleBlob)) {
                return true;
            }
        }

        return false;
    }

    private function parseFirstEngineCc(string $raw): ?int
    {
        $raw = strtolower($raw);
        if (preg_match('/(\d{2,4})\s*cc\b/', $raw, $m)) {
            $n = (int) $m[1];

            return ($n >= 30 && $n <= 3500) ? $n : null;
        }

        return null;
    }

    private function resolveBikeBrandId(string $name): ?int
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

        $existing = Brand::query()->where('slug', $slug)->first();
        if ($existing) {
            if ($existing->vehicle_class === 'car') {
                $existing->vehicle_class = 'both';
                $existing->save();
            }
            $this->brandIdsBySlug[$slug] = $existing->id;

            return $existing->id;
        }

        $brand = Brand::query()->create([
            'slug' => $slug,
            'name' => $name,
            'vehicle_class' => 'bike',
        ]);

        $this->brandIdsBySlug[$slug] = $brand->id;

        return $brand->id;
    }

    private function resolveVehicleModelId(?int $brandId, string $modelName): ?int
    {
        $modelName = trim($modelName);
        if ($brandId === null || $modelName === '') {
            return null;
        }

        $slug = Str::slug($modelName);
        if ($slug === '') {
            return null;
        }

        $cacheKey = $brandId.':'.$slug;
        if (isset($this->vehicleModelIds[$cacheKey])) {
            return $this->vehicleModelIds[$cacheKey];
        }

        $vm = VehicleModel::query()->updateOrCreate(
            ['brand_id' => $brandId, 'slug' => $slug],
            ['name' => $modelName]
        );

        $this->vehicleModelIds[$cacheKey] = $vm->id;

        return $vm->id;
    }

    private function syncMedia(Listing $listing, string $urlsRaw): void
    {
        $urlsRaw = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $urlsRaw));
        if ($urlsRaw === '') {
            return;
        }

        $urls = [];

        foreach (preg_split('/\s*\|\s*/', $urlsRaw) ?: [] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }
            if (preg_match_all('#https?://[^\s|]+#i', $chunk, $found)) {
                foreach ($found[0] as $u) {
                    $urls[] = $this->normalizeExternalImageUrl($u);
                }
            }
        }

        if ($urls === []) {
            preg_match_all('#https?://[^\s|]+#i', $urlsRaw, $found);
            foreach ($found[0] ?? [] as $u) {
                $urls[] = $this->normalizeExternalImageUrl($u);
            }
        }

        $urls = array_values(array_unique(array_filter($urls)));

        if (count($urls) > 40) {
            $urls = array_slice($urls, 0, 40);
        }

        // Bikroy CDN paths embed `/WxH/cropped` — scrape order often puts tiny thumbs first.
        // Store largest variant first so `media[0]` is usable as the listing cover without reprocessing.
        $urls = $this->banglarSortImageUrlsByResolution($urls);

        ListingMedia::query()->where('listing_id', $listing->id)->delete();

        foreach ($urls as $order => $url) {
            ListingMedia::query()->create([
                'listing_id' => $listing->id,
                'disk' => 'external',
                'path' => $url,
                'type' => 'image',
                'sort_order' => $order,
            ]);
        }
    }

    private function normalizeExternalImageUrl(string $url): string
    {
        $url = trim($url);
        $url = rtrim($url, '.,);\'"');

        return $url;
    }

    /**
     * @param  array<int, string>  $urls
     * @return array<int, string>
     */
    private function banglarSortImageUrlsByResolution(array $urls): array
    {
        if (count($urls) <= 1) {
            return $urls;
        }

        $indexed = [];
        foreach ($urls as $i => $u) {
            $indexed[] = ['u' => $u, 'i' => $i];
        }

        usort($indexed, function (array $a, array $b): int {
            $sa = $this->banglarImageUrlPixelScore($a['u']);
            $sb = $this->banglarImageUrlPixelScore($b['u']);
            if ($sb !== $sa) {
                return $sb <=> $sa;
            }

            return $a['i'] <=> $b['i'];
        });

        return array_column($indexed, 'u');
    }

    private function banglarImageUrlPixelScore(string $url): int
    {
        if (preg_match('#/(\d+)/(\d+)/cropped\.#i', $url, $m)) {
            return max(1, (int) $m[1] * (int) $m[2]);
        }

        return 0;
    }
}
