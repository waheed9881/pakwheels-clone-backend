<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table): void {
            $table->dropUnique(['code']);
            $table->foreignId('dealer_id')->nullable()->after('id')->constrained('dealers')->nullOnDelete();
            $table->unique(['dealer_id', 'code']);
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->foreignId('dealer_id')->nullable()->after('id')->constrained('dealers')->nullOnDelete();
            $table->index(['dealer_id', 'entry_date']);
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('dealer_id')->nullable()->after('id')->constrained('dealers')->nullOnDelete();
            $table->index(['dealer_id', 'incurred_on']);
        });

        Schema::table('departments', function (Blueprint $table): void {
            $table->dropUnique(['name']);
            $table->foreignId('dealer_id')->nullable()->after('id')->constrained('dealers')->nullOnDelete();
            $table->unique(['dealer_id', 'name']);
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->foreignId('dealer_id')->nullable()->after('id')->constrained('dealers')->nullOnDelete();
            $table->index(['dealer_id', 'department_id']);
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->foreignId('dealer_id')->nullable()->after('id')->constrained('dealers')->nullOnDelete();
            $table->index(['dealer_id', 'pay_date']);
        });

        foreach (DB::table('employees')->whereNotNull('department_id')->cursor() as $row) {
            $did = DB::table('departments')->where('id', $row->department_id)->value('dealer_id');
            DB::table('employees')->where('id', $row->id)->update(['dealer_id' => $did]);
        }
    }

    public function down(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'pay_date']);
            $table->dropConstrainedForeignId('dealer_id');
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'department_id']);
            $table->dropConstrainedForeignId('dealer_id');
        });

        Schema::table('departments', function (Blueprint $table): void {
            $table->dropUnique(['dealer_id', 'name']);
            $table->dropConstrainedForeignId('dealer_id');
            $table->unique('name');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'incurred_on']);
            $table->dropConstrainedForeignId('dealer_id');
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex(['dealer_id', 'entry_date']);
            $table->dropConstrainedForeignId('dealer_id');
        });

        Schema::table('chart_of_accounts', function (Blueprint $table): void {
            $table->dropUnique(['dealer_id', 'code']);
            $table->dropConstrainedForeignId('dealer_id');
            $table->unique('code');
        });
    }
};
