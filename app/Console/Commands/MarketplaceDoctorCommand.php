<?php

namespace App\Console\Commands;

use App\Models\Category;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

class MarketplaceDoctorCommand extends Command
{
    protected $signature = 'marketplace:doctor
                            {--url=http://127.0.0.1:8000 : Laravel base URL (no trailing slash)}';

    protected $description = 'Compare DB category count vs GET /api/v1/categories (catches stale php artisan serve).';

    public function handle(): int
    {
        $base = rtrim((string) $this->option('url'), '/');
        $dbRoots = Category::query()->whereNull('parent_id')->where('is_active', true)->count();

        $this->info("Database active root categories: {$dbRoots}");

        try {
            $response = Http::timeout(8)
                ->withHeaders(['Accept' => 'application/json'])
                ->get($base.'/api/v1/categories');
        } catch (Throwable $e) {
            $this->warn('HTTP probe failed: '.$e->getMessage());
            $this->line('Start Laravel (`php artisan serve`), then run `php artisan marketplace:doctor` again.');

            return self::SUCCESS;
        }

        $body = $response->body();
        $trim = trim($body);

        if ($trim === '' || ($trim[0] !== '{' && $trim[0] !== '[')) {
            $this->error('HTTP response is not JSON — wrong URL, HTML error page, or Vite served /api without proxy.');
            $this->line(substr($body, 0, 240));

            return self::FAILURE;
        }

        /** @var array<string, mixed>|null $json */
        $json = json_decode($body, true);
        $rows = $json['data'] ?? null;
        $httpRoots = is_array($rows) ? count($rows) : null;

        if ($httpRoots === null) {
            $this->error('Unexpected JSON from /api/v1/categories.');

            return self::FAILURE;
        }

        $this->info("HTTP /api/v1/categories root count: {$httpRoots}");

        if ($dbRoots > 0 && $httpRoots === 0) {
            $this->error(
                'Mismatch: database has categories but HTTP returned none. Stop every `php artisan serve` on this port and start a fresh one from this project’s backend folder.',
            );

            return self::FAILURE;
        }

        if ($dbRoots === 0 && $httpRoots === 0) {
            $this->warn('Catalog empty in DB and over HTTP — run `php artisan marketplace:ensure`.');

            return self::FAILURE;
        }

        $this->info('OK: HTTP and database agree.');

        return self::SUCCESS;
    }
}
