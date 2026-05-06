<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auctions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('dealer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->decimal('starting_bid', 14, 2);
            $table->decimal('bid_increment', 14, 2)->default(5000);
            $table->decimal('reserve_price', 14, 2)->nullable();
            $table->string('auction_sheet_url', 2048)->nullable();
            $table->string('status', 24)->default('active')->index();
            $table->timestamp('starts_at')->nullable()->index();
            $table->timestamp('ends_at')->index();
            $table->decimal('current_high_amount', 14, 2)->nullable();
            $table->unsignedBigInteger('leading_bid_id')->nullable();
            $table->unsignedInteger('bid_count')->default(0);
            $table->timestamps();

            $table->index(['dealer_id', 'status']);
            $table->index(['listing_id', 'status']);
        });

        Schema::create('auction_bids', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('auction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();

            $table->index(['auction_id', 'amount']);
            $table->index(['auction_id', 'created_at']);
        });

        Schema::table('auctions', function (Blueprint $table): void {
            $table->foreign('leading_bid_id')->references('id')->on('auction_bids')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('auctions', function (Blueprint $table): void {
            $table->dropForeign(['leading_bid_id']);
        });
        Schema::dropIfExists('auction_bids');
        Schema::dropIfExists('auctions');
    }
};
