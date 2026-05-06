<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_model_id')->nullable()->constrained()->nullOnDelete();
            $table->string('listing_type', 32);
            $table->string('title');
            $table->string('slug')->index();
            $table->text('description')->nullable();
            $table->decimal('price', 14, 2)->nullable();
            $table->string('currency', 8)->default('BDT');
            $table->string('condition', 32)->default('used');
            $table->string('status', 32)->default('draft');
            $table->boolean('featured')->default(false);
            $table->boolean('urgent')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('view_count')->default(0);
            $table->unsignedBigInteger('inquiry_count')->default(0);
            $table->unsignedBigInteger('wishlist_count')->default(0);
            $table->string('location_city')->nullable();
            $table->decimal('location_lat', 10, 7)->nullable();
            $table->decimal('location_lng', 10, 7)->nullable();
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->unsignedInteger('mileage_km')->nullable();
            $table->string('fuel_type')->nullable();
            $table->string('transmission')->nullable();
            $table->json('compatibility_years')->nullable();
            $table->json('dynamic_attributes')->nullable();
            $table->text('search_blob')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'listing_type']);
            $table->index(['dealer_id', 'status']);
            $table->index(['location_city', 'status']);
        });

        Schema::create('listing_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('disk')->default('public');
            $table->string('path');
            $table->string('type', 16)->default('image');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('listing_boost_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('boost_type', 32);
            $table->string('status', 32)->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('listing_inquiries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('message')->nullable();
            $table->decimal('offer_amount', 14, 2)->nullable();
            $table->string('status', 32)->default('open');
            $table->timestamps();
            $table->index(['listing_id', 'buyer_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_inquiries');
        Schema::dropIfExists('listing_boost_orders');
        Schema::dropIfExists('listing_media');
        Schema::dropIfExists('listings');
    }
};
