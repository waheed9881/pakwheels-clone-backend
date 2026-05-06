<?php

namespace App\Support;

/** Helpers for listing JSON payloads — hide importer/seeder-only metadata from API clients. */
final class ListingDynamicAttributes
{
    /** Keys written only by seeders or bulk imports; must not appear in buyer-facing UI. */
    private const INTERNAL_KEYS = [
        'seed_source',
        'seed_slug',
        'posted_time_seed',
    ];

    /**
     * @param  array<string, mixed>|null  $attrs
     * @return array<string, mixed>|null
     */
    public static function forApiResponse(?array $attrs): ?array
    {
        if ($attrs === null) {
            return null;
        }
        foreach (self::INTERNAL_KEYS as $k) {
            unset($attrs[$k]);
        }

        return $attrs;
    }
}
