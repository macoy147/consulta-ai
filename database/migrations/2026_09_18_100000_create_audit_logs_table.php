<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            // Numeric references survive source deletion without copying personal record content.
            $table->unsignedBigInteger('actor_user_id')->nullable()->index();
            $table->string('actor_role', 30)->nullable();
            $table->string('category', 30)->index();
            $table->string('action', 80)->index();
            $table->string('subject_type', 50)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('facts');
            $table->timestamp('occurred_at')->index();
            $table->index(['subject_type', 'subject_id']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER audit_logs_no_update BEFORE UPDATE ON audit_logs BEGIN SELECT RAISE(ABORT, 'Audit records cannot be changed.'); END");
            DB::unprepared("CREATE TRIGGER audit_logs_no_delete BEFORE DELETE ON audit_logs BEGIN SELECT RAISE(ABORT, 'Audit records cannot be deleted.'); END");
        }
    }
    public function down(): void { Schema::dropIfExists('audit_logs'); }
};
