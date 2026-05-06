<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->foreignId('dealer_id')->nullable()->after('listing_id')->constrained('dealers')->nullOnDelete();
            $table->index(['dealer_id', 'listing_id']);
        });

        foreach (DB::table('conversations')->whereNotNull('listing_id')->whereNull('dealer_id')->cursor() as $row) {
            $did = DB::table('listings')->where('id', $row->listing_id)->value('dealer_id');
            if ($did !== null) {
                DB::table('conversations')->where('id', $row->id)->update(['dealer_id' => $did]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'listing_id']);
            $table->dropConstrainedForeignId('dealer_id');
        });
    }
};
