<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('departments')) {
            return;
        }

        if (DB::table('departments')->whereNull('dealer_id')->exists()) {
            return;
        }

        $now = now();
        foreach (['Operations', 'Customer Support', 'Finance'] as $name) {
            DB::table('departments')->insert([
                'name' => $name,
                'dealer_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('departments')) {
            return;
        }

        DB::table('departments')
            ->whereNull('dealer_id')
            ->whereIn('name', ['Operations', 'Customer Support', 'Finance'])
            ->delete();
    }
};
