<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('designations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'name']);
        });

        Schema::create('salary_advances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('requested_on')->nullable();
            $table->string('status', 32)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['dealer_id', 'status']);
        });

        Schema::create('recruitment_openings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 32)->default('open');
            $table->date('deadline')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'status']);
        });

        Schema::create('interview_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recruitment_opening_id')->nullable()->constrained()->nullOnDelete();
            $table->string('candidate_name');
            $table->string('candidate_email')->nullable();
            $table->timestamp('scheduled_at');
            $table->string('status', 32)->default('scheduled');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'scheduled_at']);
        });

        Schema::create('employee_lifecycle_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 32);
            $table->date('event_date');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'event_type']);
        });

        Schema::create('performance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('review_date');
            $table->decimal('rating', 4, 2)->nullable();
            $table->text('summary')->nullable();
            $table->text('goals')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'review_date']);
        });

        Schema::create('training_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->date('completed_on')->nullable();
            $table->string('provider')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'completed_on']);
        });

        Schema::create('employee_benefits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('benefit_type', 64);
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'benefit_type']);
        });

        Schema::create('hr_announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('body');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['dealer_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_announcements');
        Schema::dropIfExists('employee_benefits');
        Schema::dropIfExists('training_records');
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('employee_lifecycle_events');
        Schema::dropIfExists('interview_schedules');
        Schema::dropIfExists('recruitment_openings');
        Schema::dropIfExists('salary_advances');
        Schema::dropIfExists('designations');
    }
};
