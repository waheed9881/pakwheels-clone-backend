<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Showroom owner (dealers.owner_user_id) is not an Employee roster row; remove legacy bootstrap stubs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('employees') || ! DB::getSchemaBuilder()->hasTable('dealers')) {
            return;
        }

        foreach (DB::table('dealers')->select('id', 'owner_user_id')->cursor() as $row) {
            DB::table('employees')
                ->where('dealer_id', $row->id)
                ->where('user_id', $row->owner_user_id)
                ->delete();
        }
    }

    public function down(): void
    {
        // Irreversible: we do not recreate Owner designation stubs.
    }
};
