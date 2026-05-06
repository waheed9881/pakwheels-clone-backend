<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('dealer_branch_id')->nullable()->constrained('dealer_branches')->nullOnDelete();
            $table->string('record_type', 64)->index();
            $table->string('title');
            $table->string('reference')->nullable()->index();
            $table->string('counterparty')->nullable();
            $table->string('status', 32)->default('draft')->index();
            $table->decimal('amount', 14, 2);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->date('recorded_on')->index();
            $table->date('due_on')->nullable()->index();
            $table->json('meta')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['dealer_id', 'record_type', 'recorded_on'], 'finance_records_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_records');
    }
};
