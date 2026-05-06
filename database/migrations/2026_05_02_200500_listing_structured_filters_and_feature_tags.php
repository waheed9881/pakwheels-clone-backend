<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->string('assembly_type', 32)->nullable()->index();
            $table->string('registration_region', 32)->nullable()->index();
        });

        Schema::create('listing_feature_tags', function (Blueprint $table): void {
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('tag', 48);
            $table->timestamps();
            $table->unique(['listing_id', 'tag']);
            $table->index('tag');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_feature_tags');

        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn(['assembly_type', 'registration_region']);
        });
    }
};
