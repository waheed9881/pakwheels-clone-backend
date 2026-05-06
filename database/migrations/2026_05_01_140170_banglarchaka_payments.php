<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('payer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('payable');
            $table->decimal('amount', 14, 2);
            $table->string('currency', 8)->default('BDT');
            $table->string('method', 32);
            $table->string('status', 32)->default('pending');
            $table->string('gateway_reference')->nullable()->index();
            $table->json('gateway_payload')->nullable();
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->timestamps();
            $table->index(['status', 'method']);
        });

        Schema::create('payment_gateway_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 32);
            $table->string('direction', 16);
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('status', 32)->default('pending');
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_gateway_logs');
        Schema::dropIfExists('payments');
    }
};
