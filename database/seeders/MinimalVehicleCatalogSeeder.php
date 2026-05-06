<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\VehicleModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Baseline makes/models when BanglarChaka CSV imports are skipped — keeps Post Ad model dropdowns usable.
 */
class MinimalVehicleCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'name' => 'Toyota',
                'vehicle_class' => 'car',
                'models' => ['Corolla', 'Camry', 'Yaris', 'Fortuner', 'Hilux', 'Prius', 'Land Cruiser', 'CH-R', 'RAV4', 'Vitz', 'Axio', 'Belta'],
            ],
            [
                'name' => 'Honda',
                'vehicle_class' => 'both',
                'models' => ['City', 'Civic', 'BR-V', 'CR-V', 'Accord', 'HR-V', 'CD 70', 'CD 125', 'CB 125F', 'CB 150F', 'Pridor', 'CB 250F'],
            ],
            [
                'name' => 'Suzuki',
                'vehicle_class' => 'both',
                'models' => ['Swift', 'Cultus', 'Alto', 'Wagon R', 'Vitara', 'Jimny', 'Mehran', 'Bolan', 'GS 150', 'GR 150', 'Hayabusa'],
            ],
            [
                'name' => 'Hyundai',
                'vehicle_class' => 'car',
                'models' => ['Tucson', 'Santa Fe', 'Elantra', 'Sonata', 'Ioniq', 'Accent', 'Venue'],
            ],
            [
                'name' => 'Kia',
                'vehicle_class' => 'car',
                'models' => ['Sportage', 'Sorento', 'Picanto', 'Stonic', 'Cerato', 'Rio'],
            ],
            [
                'name' => 'Nissan',
                'vehicle_class' => 'car',
                'models' => ['Sunny', 'Patrol', 'Juke', 'X-Trail', 'Navara'],
            ],
            [
                'name' => 'Mitsubishi',
                'vehicle_class' => 'car',
                'models' => ['Lancer', 'Pajero', 'Outlander', 'Mirage', 'Attrage'],
            ],
            [
                'name' => 'Changan',
                'vehicle_class' => 'car',
                'models' => ['Alsvin', 'CS35 Plus', 'CS55', 'CX70', 'UNI-K'],
            ],
            [
                'name' => 'MG',
                'vehicle_class' => 'car',
                'models' => ['ZS', 'HS', 'RX8', 'GT'],
            ],
            [
                'name' => 'Proton',
                'vehicle_class' => 'car',
                'models' => ['Saga', 'Persona', 'X70', 'X50'],
            ],
            [
                'name' => 'Yamaha',
                'vehicle_class' => 'bike',
                'models' => ['YZF-R15', 'FZ-S', 'Saluto', 'Ray ZR', 'MT-15', 'FZS Fi'],
            ],
            [
                'name' => 'United',
                'vehicle_class' => 'bike',
                'models' => ['US 70', 'US 100', 'US 125', 'US 150'],
            ],
            [
                'name' => 'Road Prince',
                'vehicle_class' => 'bike',
                'models' => ['RP 70', 'RP 100', 'RP 125', 'Wego', 'Joy'],
            ],
            [
                'name' => 'Super Power',
                'vehicle_class' => 'bike',
                'models' => ['SP 70', 'SP 100', 'SP 125', 'Archi', 'Leopard'],
            ],
            [
                'name' => 'Unique',
                'vehicle_class' => 'bike',
                'models' => ['UD 70', 'UD 100', 'UD 125', 'Crossfit'],
            ],
            [
                'name' => 'Zongshen',
                'vehicle_class' => 'bike',
                'models' => ['ZS 125', 'RX3', 'RX1'],
            ],
            [
                'name' => 'BMW',
                'vehicle_class' => 'car',
                'models' => ['3 Series', '5 Series', 'X1', 'X3', 'X5'],
            ],
            [
                'name' => 'Mercedes-Benz',
                'vehicle_class' => 'car',
                'models' => ['C-Class', 'E-Class', 'S-Class', 'GLC', 'GLE'],
            ],
        ];

        foreach ($catalog as $row) {
            $slug = Str::slug($row['name']);
            if ($slug === '') {
                continue;
            }

            $brand = Brand::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $row['name'],
                    'vehicle_class' => $row['vehicle_class'],
                ],
            );

            foreach ($row['models'] as $modelName) {
                $modelName = trim((string) $modelName);
                if ($modelName === '') {
                    continue;
                }
                $mSlug = Str::slug($modelName);
                if ($mSlug === '') {
                    continue;
                }
                VehicleModel::query()->updateOrCreate(
                    ['brand_id' => $brand->id, 'slug' => $mSlug],
                    ['name' => $modelName],
                );
            }
        }
    }
}
