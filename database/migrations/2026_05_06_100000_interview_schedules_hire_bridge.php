<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interview_schedules', function (Blueprint $table): void {
            $table->string('outcome', 32)->nullable()->after('status');
            $table->foreignId('linked_user_id')->nullable()->after('candidate_email')->constrained('users')->nullOnDelete();
            $table->foreignId('converted_employee_id')->nullable()->after('linked_user_id')->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('interview_schedules', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('converted_employee_id');
            $table->dropConstrainedForeignId('linked_user_id');
            $table->dropColumn('outcome');
        });
    }
};
