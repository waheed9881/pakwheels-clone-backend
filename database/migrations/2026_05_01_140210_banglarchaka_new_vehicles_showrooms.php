<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('new_vehicle_catalog_models', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('vehicle_class', 16);
            $table->string('slug');
            $table->string('name');
            $table->boolean('is_upcoming')->default(false);
            $table->date('expected_launch_date')->nullable();
            $table->text('summary')->nullable();
            $table->json('gallery_paths')->nullable();
            $table->string('brochure_path')->nullable();
            $table->string('interior_360_url')->nullable();
            $table->string('exterior_360_url')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'slug']);
            $table->index(['is_upcoming', 'vehicle_class']);
        });

        Schema::create('new_vehicle_catalog_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_model_id')->constrained('new_vehicle_catalog_models')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('showroom_price', 14, 2)->nullable();
            $table->decimal('on_road_price', 14, 2)->nullable();
            $table->json('colors')->nullable();
            $table->json('specs')->nullable();
            $table->string('availability_status', 32)->default('available');
            $table->timestamps();
        });

        Schema::create('official_showrooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_authorized')->default(false);
            $table->json('contact')->nullable();
            $table->timestamps();
            $table->index(['brand_id', 'city']);
        });

        Schema::create('brand_news_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_news_items');
        Schema::dropIfExists('official_showrooms');
        Schema::dropIfExists('new_vehicle_catalog_variants');
        Schema::dropIfExists('new_vehicle_catalog_models');
    }
};
