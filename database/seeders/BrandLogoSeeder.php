<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;

/**
 * Fills {@see Brand::$logo_path} with stable HTTPS SVG URLs (Simple Icons CDN)
 * so listing/browse UIs can show make logos without hosting assets.
 */
class BrandLogoSeeder extends Seeder
{
    private const SIMPLE_ICONS_VERSION = '13.15.0';

    /**
     * Brands missing from Simple Icons — full HTTPS URLs (Wikimedia / public logo mirrors).
     */
    private const EXTRA_LOGOS = [
        'dfsk' => 'https://upload.wikimedia.org/wikipedia/en/4/42/Dongfeng_Sokon_%28DFSK%29_logo.svg',
        'haval' => 'https://www.carlogos.org/logo/Haval-logo.png',
    ];

    /**
     * {@see Brand::$slug} => Simple Icons icon slug (when different).
     */
    private const SLUG_TO_ICON = [
        'mercedes-benz' => 'mercedes',
        'rolls-royce' => 'rollsroyce',
        'alfa-romeo' => 'alfaromeo',
        'aston-martin' => 'astonmartin',
        'land-rover' => 'landrover',
        'yamaha' => 'yamahamotorcorporation',
    ];

    /**
     * Simple Icons slugs verified for this package version (automotive).
     * Brands whose slug matches after {@see self::SLUG_TO_ICON} get a logo URL.
     */
    private const ICON_SLUGS = [
        'acura',
        'alfaromeo',
        'astonmartin',
        'audi',
        'bentley',
        'bmw',
        'bugatti',
        'cadillac',
        'chevrolet',
        'chrysler',
        'citroen',
        'dacia',
        'daihatsu',
        'ducati',
        'ferrari',
        'fiat',
        'ford',
        'honda',
        'hyundai',
        'infiniti',
        'isuzu',
        'iveco',
        'jaguar',
        'jeep',
        'kia',
        'koenigsegg',
        'ktm',
        'lamborghini',
        'landrover',
        'lexus',
        'lucid',
        'man',
        'maserati',
        'mazda',
        'mclaren',
        'mercedes',
        'mg',
        'mini',
        'mitsubishi',
        'mahindra',
        'nissan',
        'opel',
        'peugeot',
        'polestar',
        'porsche',
        'proton',
        'ram',
        'renault',
        'rollsroyce',
        'scania',
        'seat',
        'skoda',
        'smart',
        'subaru',
        'suzuki',
        'tata',
        'tesla',
        'toyota',
        'vauxhall',
        'vespa',
        'volkswagen',
        'volvo',
        'yamahamotorcorporation',
    ];

    public function run(): void
    {
        $base = 'https://cdn.jsdelivr.net/npm/simple-icons@'.self::SIMPLE_ICONS_VERSION.'/icons/';
        $allowed = array_flip(self::ICON_SLUGS);

        foreach (Brand::query()->cursor() as $brand) {
            if (isset(self::EXTRA_LOGOS[$brand->slug])) {
                $brand->forceFill([
                    'logo_path' => self::EXTRA_LOGOS[$brand->slug],
                ])->save();

                continue;
            }

            $iconSlug = self::SLUG_TO_ICON[$brand->slug] ?? $brand->slug;
            if (! isset($allowed[$iconSlug])) {
                continue;
            }

            $brand->forceFill([
                'logo_path' => $base.$iconSlug.'.svg',
            ])->save();
        }
    }
}
