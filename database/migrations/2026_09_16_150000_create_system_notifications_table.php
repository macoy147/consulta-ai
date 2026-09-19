<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_role', 30);
            $table->string('delivery_key', 180)->unique();
            $table->string('notification_type', 60);
            $table->string('title');
            $table->text('message');
            $table->foreignId('consultation_case_id')->nullable()->constrained('consultation_cases')->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->cascadeOnDelete();
            $table->foreignId('referral_id')->nullable()->constrained('referrals')->cascadeOnDelete();
            $table->foreignId('case_event_id')->nullable()->constrained('case_events')->nullOnDelete();
            $table->timestamp('delivered_at');
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'recipient_role', 'is_read']);
        });
    }
    public function down(): void { Schema::dropIfExists('system_notifications'); }
};
