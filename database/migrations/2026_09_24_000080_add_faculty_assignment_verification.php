<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['sqlite', 'mysql'], true)) throw new RuntimeException('Faculty verification requires a verified database driver.');
        foreach (['source_reference', 'verified_by', 'verified_at', 'verified_schedule_revision'] as $column) {
            if (Schema::hasColumn('faculty_assignments', $column)) throw new RuntimeException('Review the Faculty verification migration state before continuing.');
        }
        Schema::table('faculty_assignments', function (Blueprint $table) use ($driver) {
            $table->string('source_reference', 255)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            if ($driver === 'mysql') $table->unsignedInteger('verified_schedule_revision')->nullable();
        });
        if ($driver === 'sqlite') DB::statement('ALTER TABLE faculty_assignments ADD COLUMN verified_schedule_revision INTEGER NULL CHECK (verified_schedule_revision IS NULL OR verified_schedule_revision > 0)');
        else DB::statement('ALTER TABLE faculty_assignments ADD CONSTRAINT faculty_assignment_verified_revision_positive CHECK (verified_schedule_revision IS NULL OR verified_schedule_revision > 0)');
    }

    public function down(): void
    {
        if (DB::table('faculty_assignments')->whereNotNull('source_reference')->orWhereNotNull('verified_by')
            ->orWhereNotNull('verified_at')->orWhereNotNull('verified_schedule_revision')->exists()) {
            throw new RuntimeException('Faculty verification history cannot be discarded. Apply a forward fix.');
        }
        if (DB::getDriverName() === 'mysql') {
            $version = (string) DB::selectOne('SELECT VERSION() AS version')->version;
            DB::statement('ALTER TABLE faculty_assignments DROP '.(str_contains(strtolower($version), 'mariadb') ? 'CONSTRAINT' : 'CHECK').' faculty_assignment_verified_revision_positive');
        }
        Schema::table('faculty_assignments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['source_reference', 'verified_at', 'verified_schedule_revision']);
        });
    }
};
