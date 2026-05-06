<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('featured_until')->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->json('meta')->nullable();
        });

        Schema::create('featured_boost_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->unsignedSmallInteger('duration_days');
            $table->decimal('price', 14, 2);
            $table->string('currency', 8)->default('BDT');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('featured_boost_packages');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('meta');
        });

        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('featured_until');
        });
    }
};
