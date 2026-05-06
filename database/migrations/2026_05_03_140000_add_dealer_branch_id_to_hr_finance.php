<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->foreignId('dealer_branch_id')->nullable()->after('department_id')->constrained('dealer_branches')->nullOnDelete();
            $table->index(['dealer_id', 'dealer_branch_id']);
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->foreignId('dealer_branch_id')->nullable()->after('dealer_id')->constrained('dealer_branches')->nullOnDelete();
            $table->index(['dealer_id', 'dealer_branch_id']);
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('dealer_branch_id')->nullable()->after('dealer_id')->constrained('dealer_branches')->nullOnDelete();
            $table->index(['dealer_id', 'dealer_branch_id']);
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'dealer_branch_id']);
            $table->dropConstrainedForeignId('dealer_branch_id');
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'dealer_branch_id']);
            $table->dropConstrainedForeignId('dealer_branch_id');
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'dealer_branch_id']);
            $table->dropConstrainedForeignId('dealer_branch_id');
        });
    }
};
