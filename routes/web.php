<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/**
 * Seed marketplace listings via GET — runs ListingDemoSeeder (not categories).
 *
 * Production / staging `APP_ENV` unchanged: set `DEV_SEED_KEY` in `.env` (long random string) and call:
 *   GET /dev/seed-listings?key=SAME_VALUE
 * Local: leave `DEV_SEED_KEY` empty for open access, or set it like production.
 */
Route::middleware('throttle:12,1')->get('/dev/seed-listings', function (Request $request) {
    $secret = (string) config('app.dev_seed_key', '');
    $providedKey = $request->query('key');

    if ($secret !== '') {
        if (! hash_equals($secret, (string) $providedKey)) {
            abort(403, 'Provide ?key= matching DEV_SEED_KEY.');
        }
    } elseif (! app()->isLocal()) {
        abort(404);
    }

    try {
        Artisan::call('db:seed', [
            '--class' => \Database\Seeders\ListingDemoSeeder::class,
            '--force' => true,
            '--no-interaction' => true,
        ]);

        return response()->json([
            'ok' => true,
            'seed' => 'ListingDemoSeeder',
            'hint' => 'Requires CategorySeeder + DealerAccountsSeeder data (used-cars, demo-showroom-dhaka).',
            'output' => Artisan::output() !== '' ? trim(Artisan::output()) : null,
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'ok' => false,
            'error' => $e->getMessage(),
        ], 500);
    }
})->name('dev.seed-listings');

Route::middleware('throttle:30,1')->get('/dev/db-status', function (Request $request) {
    $secret = (string) config('app.dev_seed_key', '');
    $providedKey = $request->query('key');
    $allowPublic = filter_var(env('DEV_DB_STATUS_PUBLIC', false), FILTER_VALIDATE_BOOLEAN);

    if ($secret !== '') {
        if (! hash_equals($secret, (string) $providedKey)) {
            if (! $allowPublic) {
                abort(403, 'Provide ?key= matching DEV_SEED_KEY.');
            }
        }
    } elseif (! app()->isLocal() && ! $allowPublic) {
        abort(404);
    }

    $default = config('database.default');
    $cfg = config("database.connections.{$default}", []);

    return response()->json([
        'ok' => true,
        'app_env' => app()->environment(),
        'database' => [
            'default' => $default,
            'driver' => $cfg['driver'] ?? null,
            'host' => $cfg['host'] ?? null,
            'port' => $cfg['port'] ?? null,
            'database' => $cfg['database'] ?? null,
            'username' => $cfg['username'] ?? null,
        ],
        'counts' => [
            'users' => DB::table('users')->count(),
            'listings' => DB::table('listings')->count(),
            'used_car_listings' => DB::table('listings')->where('listing_type', 'used_car')->count(),
            'used_bike_listings' => DB::table('listings')->where('listing_type', 'used_bike')->count(),
            'brands' => DB::table('brands')->count(),
            'vehicle_models' => DB::table('vehicle_models')->count(),
            'categories' => DB::table('categories')->count(),
        ],
    ]);
})->name('dev.db-status');
