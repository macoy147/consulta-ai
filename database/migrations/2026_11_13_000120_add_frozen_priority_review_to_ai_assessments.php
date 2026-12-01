<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_assessments', function (Blueprint $table) {
            // Encrypted payloads contain model provenance/evidence and the separate
            // faculty decision. Existing initial triage and category review survive.
            $table->longText('priority_ai_payload')->nullable();
            $table->longText('priority_ai_review')->nullable();
            $table->unsignedInteger('priority_ai_revision')->default(0);
            $table->timestamp('priority_ai_generated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_assessments', function (Blueprint $table) {
            $table->dropColumn(['priority_ai_payload', 'priority_ai_review', 'priority_ai_revision', 'priority_ai_generated_at']);
        });
    }
};
