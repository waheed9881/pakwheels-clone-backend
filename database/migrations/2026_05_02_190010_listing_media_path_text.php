<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('listing_media')) {
            return;
        }

        /** @phpstan-ignore-next-line */
        $driver = Schema::getConnection()->getDriverName();

        /** @phpstan-ignore-next-line */
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE listing_media ALTER COLUMN path TYPE TEXT USING path::TEXT');

            return;
        }

        /** @phpstan-ignore-next-line */
        if (in_array($driver, ['mysql', 'mariadb'], true)) {

            /** @phpstan-ignore-next-line */
            DB::statement('ALTER TABLE listing_media MODIFY path MEDIUMTEXT NOT NULL');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('listing_media')) {
            return;
        }

        /** @phpstan-ignore-next-line */
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE listing_media ALTER COLUMN path TYPE VARCHAR(255) USING LEFT(path::text, 255)');
        }
    }
};
