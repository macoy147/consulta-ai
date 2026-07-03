<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('institutional_id', 50)->unique();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->enum('role', ['student', 'faculty', 'dean', 'guidance_sao', 'admin']);
            $table->enum('account_status', ['active', 'inactive'])->default('active');
            $table->string('contact_number', 30)->nullable();
            $table->string('position_title')->nullable();
            $table->string('department_name')->nullable();
            $table->string('office_type')->nullable();
            $table->string('office_location')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->boolean('notification_email_enabled')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('subject_code', 30)->unique();
            $table->string('subject_title');
            $table->decimal('units', 4, 1)->default(3);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('academic_terms', function (Blueprint $table) {
            $table->id();
            $table->string('term_name');
            $table->string('academic_year', 20);
            $table->string('semester', 30);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('concern_categories', function (Blueprint $table) {
            $table->id();
            $table->string('category_code', 50)->unique();
            $table->string('category_name');
            $table->text('description')->nullable();
            $table->string('default_priority', 20)->default('Normal');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('program_code', 30);
            $table->string('program_name');
            $table->string('year_level', 30);
            $table->string('section_code', 30)->nullable();
            $table->string('student_status', 30)->default('enrolled');
            $table->timestamps();
        });

        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('employee_number', 50)->unique();
            $table->string('department_name')->nullable();
            $table->string('office_name')->nullable();
            $table->string('specialization')->nullable();
            $table->boolean('can_accept_consultations')->default(false);
            $table->timestamps();
        });

        Schema::create('class_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->restrictOnDelete();
            $table->string('edp_code', 50);
            $table->string('program_code', 30)->nullable();
            $table->string('section_code', 30)->nullable();
            $table->string('day_of_week', 12);
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room_or_link')->nullable();
            $table->string('delivery_mode', 30)->default('Face-to-face');
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['academic_term_id', 'edp_code']);
        });

        Schema::create('faculty_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_offering_id')->constrained()->cascadeOnDelete();
            $table->foreignId('faculty_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('assignment_type', 30)->default('instructor');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['class_offering_id', 'faculty_user_id']);
        });

        Schema::create('study_loads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('academic_term_id')->constrained()->cascadeOnDelete();
            $table->string('program_code', 30);
            $table->string('program_name');
            $table->string('year_level', 30);
            $table->string('section_code', 30)->nullable();
            $table->string('enrollment_status', 30)->default('officially_enrolled');
            $table->string('source_reference')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['student_user_id', 'academic_term_id']);
        });

        Schema::create('study_load_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_load_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_offering_id')->constrained()->restrictOnDelete();
            $table->string('enrollment_status', 30)->default('enrolled');
            $table->timestamps();
            $table->unique(['study_load_id', 'class_offering_id']);
        });

        Schema::create('consultation_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number', 50)->unique();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('academic_term_id')->constrained()->restrictOnDelete();
            $table->foreignId('study_load_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('concern_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_faculty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_type', 30);
            $table->string('concern_title');
            $table->text('concern_description');
            $table->string('priority', 20)->default('Normal');
            $table->date('preferred_date')->nullable();
            $table->time('preferred_time')->nullable();
            $table->string('preferred_mode', 30)->default('Either');
            $table->string('request_status', 40)->default('submitted');
            $table->text('faculty_note')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['assigned_faculty_id', 'request_status']);
        });

        Schema::create('availability_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('availability_type', ['recurring', 'specific_date'])->default('recurring');
            $table->string('day_of_week', 12)->nullable();
            $table->date('available_date')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('slot_duration_minutes')->default(30);
            $table->string('mode', 30)->default('Face-to-face');
            $table->string('location_or_link')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('consultation_cases', function (Blueprint $table) {
            $table->id();
            $table->string('case_number', 50)->unique();
            $table->foreignId('consultation_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('assigned_role', 30);
            $table->string('case_status', 40)->default('open');
            $table->string('priority', 20)->default('Normal');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->text('resolution_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('routing_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->constrained()->cascadeOnDelete();
            $table->string('routing_method', 30)->default('verified_academic_data');
            $table->string('target_role', 30);
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('routing_reason');
            $table->decimal('confidence_score', 5, 2)->nullable();
            $table->boolean('is_final')->default(true);
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('assessment_method', 40)->default('rule_based_demo');
            $table->foreignId('suggested_category_id')->nullable()->constrained('concern_categories')->nullOnDelete();
            $table->string('suggested_priority', 20);
            $table->text('explanation');
            $table->string('review_status', 30)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_case_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('availability_slot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('provider_user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('scheduled_start');
            $table->dateTime('scheduled_end');
            $table->string('mode', 30);
            $table->string('location_or_link')->nullable();
            $table->string('status', 40)->default('pending_student_confirmation');
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->text('faculty_note')->nullable();
            $table->text('reschedule_reason')->nullable();
            $table->date('requested_date')->nullable();
            $table->time('requested_time')->nullable();
            $table->text('reschedule_decision_note')->nullable();
            $table->timestamp('student_confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['provider_user_id', 'scheduled_start', 'status']);
            $table->index(['student_id', 'scheduled_start', 'status']);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->string('referral_number', 50)->unique();
            $table->foreignId('consultation_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('referred_by')->constrained('users')->restrictOnDelete();
            $table->string('target_role', 30);
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_office')->nullable();
            $table->text('reason');
            $table->text('minimum_necessary_summary');
            $table->string('status', 30)->default('pending');
            $table->timestamp('referred_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('case_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
            $table->string('note_type', 30)->default('general');
            $table->string('visibility_scope', 30)->default('case_team');
            $table->string('title')->nullable();
            $table->text('content');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['case_notes', 'referrals', 'appointments', 'ai_assessments', 'routing_decisions', 'consultation_cases', 'availability_slots', 'consultation_requests', 'study_load_items', 'study_loads', 'faculty_assignments', 'class_offerings', 'staff_profiles', 'student_profiles', 'concern_categories', 'academic_terms', 'subjects', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
