<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_loads', function (Blueprint $table) {
            $table->string('submission_status', 20)->nullable()->index();
            $table->longText('verification_submission')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('study_loads')->whereNotNull('submission_status')->orWhereNotNull('verification_submission')->exists()) {
            throw new RuntimeException('Study-load submissions must be preserved. Apply a forward fix.');
        }
        Schema::table('study_loads', function (Blueprint $table) {
            $table->dropIndex(['submission_status']);
            $table->dropColumn(['submission_status', 'verification_submission']);
        });
    }
};
