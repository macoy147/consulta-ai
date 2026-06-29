<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * This migration is self-contained for the refined prototype.
         * It creates Laravel helper tables plus the CONSULTA.AI prototype feature tables.
         */

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('school_id_number')->nullable()->unique();
            $table->string('contact_number')->nullable();
            $table->string('role')->default('student'); // student, faculty, admin
            $table->string('account_status')->default('active'); // active, inactive
            $table->string('position_title')->nullable();
            $table->string('office_location')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });

        Schema::create('consultation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assigned_faculty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('concern_title');
            $table->text('concern_description');
            $table->string('category')->default('Other');
            $table->string('priority')->default('Low');
            $table->date('preferred_date')->nullable();
            $table->time('preferred_time')->nullable();
            $table->string('preferred_mode')->default('Face-to-face');
            $table->string('request_status')->default('pending');
            $table->text('faculty_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('faculty_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users')->cascadeOnDelete();
            $table->string('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedInteger('slot_duration_minutes')->default(60);
            $table->string('consultation_mode')->default('Face-to-face');
            $table->string('location_or_link')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('appointment_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faculty_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('availability_id')->nullable()->constrained('faculty_availabilities')->cascadeOnDelete();
            $table->date('slot_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('consultation_mode')->default('Face-to-face');
            $table->string('location_or_link')->nullable();
            $table->string('slot_status')->default('available'); // available, booked, expired, cancelled, blocked
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->unique(['faculty_id', 'slot_date', 'start_time'], 'unique_faculty_slot');
        });

        Schema::create('appointment_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->unique()->constrained('consultation_requests')->cascadeOnDelete();
            $table->foreignId('appointment_slot_id')->nullable()->constrained('appointment_slots')->nullOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('faculty_id')->constrained('users')->cascadeOnDelete();
            $table->date('scheduled_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('meeting_mode')->default('Face-to-face');
            $table->string('location_or_link')->nullable();
            $table->string('appointment_status')->default('scheduled');
            $table->text('faculty_note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('reschedule_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->constrained('consultation_requests')->cascadeOnDelete();
            $table->foreignId('appointment_schedule_id')->nullable()->constrained('appointment_schedules')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('faculty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('old_date')->nullable();
            $table->time('old_start_time')->nullable();
            $table->date('requested_date');
            $table->time('requested_time');
            $table->text('reason');
            $table->string('reschedule_status')->default('proposed');
            $table->timestamps();
        });

        Schema::create('appointment_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->nullable()->constrained('consultation_requests')->cascadeOnDelete();
            $table->foreignId('appointment_schedule_id')->nullable()->constrained('appointment_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status');
            $table->text('message')->nullable();
            $table->timestamps();
        });

        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('message');
            $table->string('notification_type')->default('info');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_triage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->constrained('consultation_requests')->cascadeOnDelete();
            $table->text('input_text');
            $table->string('detected_category');
            $table->string('detected_priority');
            $table->text('triage_reason')->nullable();
            $table->string('rule_used')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->foreignId('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key')->unique();
            $table->string('setting_value');
            $table->string('setting_group')->default('general');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('admin_activity_logs');
        Schema::dropIfExists('ai_triage_logs');
        Schema::dropIfExists('system_notifications');
        Schema::dropIfExists('appointment_status_logs');
        Schema::dropIfExists('reschedule_requests');
        Schema::dropIfExists('appointment_schedules');
        Schema::dropIfExists('appointment_slots');
        Schema::dropIfExists('faculty_availabilities');
        Schema::dropIfExists('consultation_requests');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
