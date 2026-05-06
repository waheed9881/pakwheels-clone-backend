<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\VehicleModel;
use Database\Seeders\Concerns\ImportsBanglarChakaCsvRows;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class BanglarChakaCarCatalogSeeder extends Seeder
{
    use ImportsBanglarChakaCsvRows;

    public function run(): void
    {
        $path = $this->resolveCsvPath();
        if ($path === null) {
            throw new RuntimeException(
                'BanglarChaka CSV required: put banglarchaka_cars_clean.csv in the repo root (next to /backend), or backend/database/seeders/data/, or set BANGLARCHAKA_CSV_PATH in .env.'
            );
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
        $brandCountBefore = Brand::query()->count();
        $modelCountBefore = VehicleModel::query()->count();

        while (($row = fgetcsv($fh)) !== false) {
            $row = $this->normalizeCsvRow($row, $header);
            if ($row === null) {
                continue;
            }

            /** @var array<string, string> $data */
            $data = array_combine($header, $row);
            if ($data === false) {
                continue;
            }

            if ($this->banglarChakaCsvRowIsBike($data)) {
                continue;
            }

            $brandId = $this->resolveCarBrandId((string) ($data['brand'] ?? ''));
            if ($brandId === null) {
                continue;
            }

            $this->resolveVehicleModelId($brandId, (string) ($data['model'] ?? ''));

            $processed++;
            if ($processed % 1000 === 0) {
                $this->command?->info('BanglarChaka car catalog CSV: '.$processed.' rows…');
            }
        }

        fclose($fh);

        $brandCountAfter = Brand::query()->count();
        $modelCountAfter = VehicleModel::query()->count();

        $this->command?->info(
            'BanglarChaka car catalog seed complete: '
            .$processed.' car rows scanned, '
            .($brandCountAfter - $brandCountBefore).' brands added, '
            .($modelCountAfter - $modelCountBefore).' vehicle models added.'
        );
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
