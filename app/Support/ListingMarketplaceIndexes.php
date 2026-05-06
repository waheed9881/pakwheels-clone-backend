<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\ListingFeatureTag;

/**
 * Persist assembly/region/feature tags derived from marketplace text fields (listing API, moderation, seed, artisan reindex).
 */
final class ListingMarketplaceIndexes
{
    /** Canonical UI slugs mapped to synonyms (haystack substring match, lowercase). */
    public static function featureSlugSynonyms(): array
    {
        return [
            'abs' => ['abs', 'anti-lock', 'anti lock', 'antilock'],
            'airbags' => ['airbag', 'air bag', 'airbags'],
            'sunroof' => ['sunroof', 'moonroof'],
            'navigation' => ['navigation', 'nav system', 'gps'],
            'cruise' => ['cruise control', 'cruise'],
            'alloy' => ['alloy rim', 'alloy wheel', 'alloy rims'],
            'climate' => ['climate control', 'dual zone', 'dual-zone', 'climate ac'],
            'android_panel' => ['android panel', 'android multimedia', 'android unit'],
            'push_start' => ['push start', 'push-start', 'keyless', 'smart key'],
        ];
    }

    /**
     * @return string[]
     */
    public static function inferFeatureTags(string $haystack): array
    {
        $blob = strtolower($haystack);
        $seen = [];
        foreach (self::featureSlugSynonyms() as $slug => $synonyms) {
            foreach ($synonyms as $syn) {
                if ($syn !== '' && str_contains($blob, strtolower($syn))) {
                    $seen[$slug] = true;
                    break;
                }
            }
        }

        return array_keys($seen);
    }

    /** @return string|null imported | local — used for discrete filters when inferable */
    public static function inferAssemblyType(?string $condition, string $titleDescriptionBlob): ?string
    {
        $b = strtolower($titleDescriptionBlob);
        if ($condition !== null && trim($condition) === 'reconditioned') {
            return 'imported';
        }
        $importSignals = ['reconditioned', 'japan', 'jdm', 'cbu', 'auction grade', 'thailand', 'singapore', 'dubai', 'imported vehicle', 'imported'];
        foreach ($importSignals as $sig) {
            $s = strtolower($sig);
            if ($s !== '' && str_contains($b, $s)) {
                return 'imported';
            }
        }
        $localSignals = ['ckd', 'local assembly', 'locally assembled',
            'assembled in bangladesh', 'bangladesh assemble'];
        foreach ($localSignals as $sig) {
            $s = strtolower($sig);
            if ($sig !== '' && str_contains($b, $s)) {
                return 'local';
            }
        }

        return null;
    }

    /** Canonical region slug (dhaka chattogram …)from free-text city column. */
    public static function inferRegistrationRegion(?string $cityRaw): ?string
    {
        if ($cityRaw === null || trim($cityRaw) === '') {
            return null;
        }
        $c = strtolower(trim(preg_replace('/\s+/u', ' ', $cityRaw)));
        foreach (self::cityNeedlesDescending() as [$needle, $region]) {
            if (str_contains($c, strtolower($needle))) {
                return $region;
            }
        }

        return null;
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    public static function cityNeedlesDescending(): array
    {
        $pairs = [
            ['narayanganj', 'dhaka'],
            ['gazipur', 'dhaka'],
            ['mymensingh', 'mymensingh'],
            ['rajshahi', 'rajshahi'],
            ['chattagram', 'chattogram'],
            ['chattogram', 'chattogram'],
            ['cumilla', 'chattogram'],
            ['cox\'s bazar', 'chattogram'],
            ['coxsbazar', 'chattogram'],
            ['sylhet', 'sylhet'],
            ['khulna', 'khulna'],
            ['jashore', 'khulna'],
            ['jessore', 'khulna'],
            ['barishal', 'barishal'],
            ['barisal', 'barishal'],
            ['rangpur', 'rangpur'],
            ['dinajpur', 'rangpur'],
            ['bogura', 'rajshahi'],
            ['bogra', 'rajshahi'],
            ['dhaka', 'dhaka'],
            ['tangail', 'dhaka'],
        ];
        usort($pairs, fn ($a, $b) => strlen((string) $b[0]) <=> strlen((string) $a[0]));

        return $pairs;
    }

    public static function persistForListing(Listing $listing): void
    {
        $blob = strtolower($listing->title.' '.($listing->description ?? '').' ');
        $listing->assembly_type = self::inferAssemblyType((string) $listing->condition, $blob);
        $listing->registration_region = self::inferRegistrationRegion($listing->location_city);
        $listing->saveQuietly();

        $tags = self::inferFeatureTags($blob);
        ListingFeatureTag::query()->where('listing_id', $listing->id)->delete();
        if ($tags !== []) {
            $rows = array_map(static fn (string $t) => ['listing_id' => $listing->id, 'tag' => $t, 'created_at' => now(), 'updated_at' => now()], $tags);
            ListingFeatureTag::query()->insert($rows);
        }
    }
}
