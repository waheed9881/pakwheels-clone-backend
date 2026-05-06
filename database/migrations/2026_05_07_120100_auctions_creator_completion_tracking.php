<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auctions', function (Blueprint $table): void {
            $table->foreignId('created_by_user_id')->nullable()->after('listing_id')->constrained('users')->nullOnDelete();
            $table->timestamp('completion_notified_at')->nullable()->after('bid_count')->index();
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table): void {
            $table->dropForeign(['created_by_user_id']);
            $table->dropColumn(['created_by_user_id', 'completion_notified_at']);
        });
    }
};
