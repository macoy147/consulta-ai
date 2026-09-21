<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['sqlite','mysql'], true)) throw new RuntimeException('Repeated meetings require a verified database driver.');
        if (Schema::hasColumn('appointments', 'meeting_number') || Schema::hasColumn('consultation_cases', 'current_appointment_id')) {
            throw new RuntimeException('Review the existing appointment migration state before continuing.');
        }
        if (DB::table('appointments')->select('consultation_case_id')->groupBy('consultation_case_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Review duplicate appointment history before migration.');
        }
        $inconsistent = DB::table('appointments as a')->leftJoin('consultation_cases as c', 'c.id', '=', 'a.consultation_case_id')
            ->leftJoin('consultation_requests as r', 'r.id', '=', 'c.consultation_request_id')
            ->where(fn ($query) => $query->whereNull('c.id')->orWhereNull('r.id')
                ->orWhereNull('c.assigned_user_id')->orWhereNull('r.assigned_faculty_id')
                ->orWhereColumn('a.student_id', '!=', 'c.student_id')->orWhereColumn('a.student_id', '!=', 'r.student_id')
                ->orWhereColumn('a.provider_user_id', '!=', 'c.assigned_user_id')->orWhereColumn('a.provider_user_id', '!=', 'r.assigned_faculty_id'))->exists();
        if ($inconsistent) throw new RuntimeException('Review appointment ownership before migration.');

        if ($driver === 'sqlite') {
            // Native operations preserve inbound FKs and existing history triggers.
            DB::statement('ALTER TABLE appointments ADD COLUMN meeting_number INTEGER NOT NULL DEFAULT 1 CHECK (meeting_number > 0)');
            DB::statement('CREATE INDEX appointments_case_history_index ON appointments (consultation_case_id)');
            DB::statement('CREATE UNIQUE INDEX appointments_case_meeting_unique ON appointments (consultation_case_id, meeting_number)');
            DB::statement('DROP INDEX appointments_consultation_case_id_unique');
            DB::statement('ALTER TABLE consultation_cases ADD COLUMN current_appointment_id INTEGER NULL REFERENCES appointments(id) ON DELETE RESTRICT');
            DB::statement('CREATE UNIQUE INDEX consultation_cases_current_appointment_unique ON consultation_cases (current_appointment_id)');
        } else {
            Schema::table('appointments', function (Blueprint $table) {
                $table->unsignedInteger('meeting_number')->default(1);
                $table->index('consultation_case_id', 'appointments_case_history_index');
                $table->unique(['consultation_case_id','meeting_number'], 'appointments_case_meeting_unique');
            });
            DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_positive_meeting_number CHECK (meeting_number > 0)');
            Schema::table('appointments', fn (Blueprint $table) => $table->dropUnique('appointments_consultation_case_id_unique'));
            Schema::table('consultation_cases', function (Blueprint $table) {
                $table->unsignedBigInteger('current_appointment_id')->nullable();
                $table->unique('current_appointment_id', 'consultation_cases_current_appointment_unique');
                $table->foreign('current_appointment_id', 'consultation_cases_current_appointment_id_foreign')->references('id')->on('appointments')->restrictOnDelete();
            });
        }
        // Query-builder writes deliberately preserve the existing updated_at fields.
        foreach (DB::table('appointments')->orderBy('id')->get(['id','consultation_case_id']) as $appointment) {
            DB::table('consultation_cases')->where('id', $appointment->consultation_case_id)->update(['current_appointment_id' => $appointment->id]);
        }
        $this->assertSingletonPointers();
    }

    public function down(): void
    {
        // No DDL occurs before every row is proven safely reversible.
        if (DB::table('appointments')->where('meeting_number', '!=', 1)->exists()
            || DB::table('appointments')->select('consultation_case_id')->groupBy('consultation_case_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Repeated appointment history cannot be rolled back. Apply a forward fix.');
        }
        $this->assertSingletonPointers();
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX consultation_cases_current_appointment_unique');
            DB::statement('ALTER TABLE consultation_cases DROP COLUMN current_appointment_id');
            DB::statement('CREATE UNIQUE INDEX appointments_consultation_case_id_unique ON appointments (consultation_case_id)');
            DB::statement('DROP INDEX appointments_case_meeting_unique');
            DB::statement('DROP INDEX appointments_case_history_index');
            DB::statement('ALTER TABLE appointments DROP COLUMN meeting_number');
        } else {
            Schema::table('consultation_cases', function (Blueprint $table) {
                $table->dropForeign('consultation_cases_current_appointment_id_foreign');
                $table->dropUnique('consultation_cases_current_appointment_unique');
                $table->dropColumn('current_appointment_id');
            });
            Schema::table('appointments', fn (Blueprint $table) => $table->unique('consultation_case_id', 'appointments_consultation_case_id_unique'));
            $maria = str_contains(strtolower((string) DB::selectOne('SELECT VERSION() AS version')->version), 'mariadb');
            DB::statement('ALTER TABLE appointments DROP '.($maria ? 'CONSTRAINT' : 'CHECK').' appointments_positive_meeting_number');
            Schema::table('appointments', function (Blueprint $table) {
                $table->dropUnique('appointments_case_meeting_unique');
                $table->dropIndex('appointments_case_history_index');
                $table->dropColumn('meeting_number');
            });
        }
    }

    private function assertSingletonPointers(): void
    {
        $bad = DB::table('consultation_cases as c')->leftJoin('appointments as a', 'a.consultation_case_id', '=', 'c.id')
            ->where(fn ($query) => $query
                ->where(fn ($empty) => $empty->whereNull('a.id')->whereNotNull('c.current_appointment_id'))
                ->orWhere(fn ($present) => $present->whereNotNull('a.id')->where(fn ($head) => $head
                    ->whereNull('c.current_appointment_id')->orWhereColumn('c.current_appointment_id', '!=', 'a.id'))))->exists();
        if ($bad) throw new RuntimeException('Appointment head pointers are inconsistent; no rollback is safe.');
    }
};
