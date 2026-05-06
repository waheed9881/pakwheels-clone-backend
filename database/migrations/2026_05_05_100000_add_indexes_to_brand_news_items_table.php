<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brand_news_items', function (Blueprint $table): void {
            $table->index('published_at', 'brand_news_items_published_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('brand_news_items', function (Blueprint $table): void {
            $table->dropIndex('brand_news_items_published_at_index');
        });
    }
};
