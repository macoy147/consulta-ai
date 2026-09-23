<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['sqlite','mysql'], true)) throw new RuntimeException('Enrollment revisions require a verified database driver.');
        if (Schema::hasColumn('study_loads', 'enrollment_revision')) throw new RuntimeException('Review the enrollment revision migration state before continuing.');
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE study_loads ADD COLUMN enrollment_revision INTEGER NOT NULL DEFAULT 1 CHECK (enrollment_revision > 0)');
        } else {
            Schema::table('study_loads', fn (Blueprint $table) => $table->unsignedInteger('enrollment_revision')->default(1));
            DB::statement('ALTER TABLE study_loads ADD CONSTRAINT study_loads_positive_revision CHECK (enrollment_revision > 0)');
        }
    }

    public function down(): void
    {
        if (DB::table('study_loads')->where('enrollment_revision', '!=', 1)->exists()) {
            throw new RuntimeException('Updated enrollment revisions cannot be rolled back. Apply a forward fix.');
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE study_loads DROP COLUMN enrollment_revision');
        } else {
            $maria = str_contains(strtolower((string) DB::selectOne('SELECT VERSION() AS version')->version), 'mariadb');
            DB::statement('ALTER TABLE study_loads DROP '.($maria ? 'CONSTRAINT' : 'CHECK').' study_loads_positive_revision');
            Schema::table('study_loads', fn (Blueprint $table) => $table->dropColumn('enrollment_revision'));
        }
    }
};
