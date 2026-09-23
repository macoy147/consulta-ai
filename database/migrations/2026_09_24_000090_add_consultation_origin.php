<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        $driver=DB::getDriverName();
        if (!in_array($driver,['sqlite','mysql'],true)) throw new RuntimeException('Consultation origin requires a verified database driver.');
        if (Schema::hasColumn('consultation_requests','initiation_source') || Schema::hasColumn('consultation_requests','initiated_by'))
            throw new RuntimeException('Review the existing consultation-origin migration state before continuing.');
        if ($driver==='sqlite') {
            // Native nullable additions preserve inbound references and existing history guards.
            DB::statement('ALTER TABLE consultation_requests ADD COLUMN initiation_source VARCHAR(16) NULL');
            DB::statement('ALTER TABLE consultation_requests ADD COLUMN initiated_by INTEGER NULL REFERENCES users(id) ON DELETE RESTRICT');
        } else {
            Schema::table('consultation_requests',function(Blueprint $table): void {
                $table->string('initiation_source',16)->nullable();
                $table->unsignedBigInteger('initiated_by')->nullable();
                $table->foreign('initiated_by','consultation_origin_author_foreign')->references('id')->on('users')->restrictOnDelete();
            });
        }
        $source=$driver==='mysql'?'BINARY NEW.initiation_source':'NEW.initiation_source';
        $shape="(NEW.initiation_source IS NULL AND NEW.initiated_by IS NULL)
            OR ({$source} = 'student' AND NEW.initiated_by IS NOT NULL AND NEW.initiated_by = NEW.student_id)
            OR ({$source} = 'faculty' AND NEW.initiated_by IS NOT NULL AND NEW.initiated_by = NEW.assigned_faculty_id)";
        if ($driver==='sqlite') {
            DB::unprepared("CREATE TRIGGER consultation_origin_valid_insert BEFORE INSERT ON consultation_requests BEGIN
                SELECT CASE WHEN NOT COALESCE(({$shape}),0) THEN RAISE(ABORT,'Invalid consultation origin.') END;
                SELECT CASE WHEN EXISTS (SELECT 1 FROM consultation_requests WHERE id=NEW.id)
                    THEN RAISE(ABORT,'Consultation origin cannot be replaced.') END; END");
            DB::unprepared("CREATE TRIGGER consultation_origin_immutable_update BEFORE UPDATE ON consultation_requests BEGIN
                SELECT CASE WHEN NOT (NEW.initiation_source IS OLD.initiation_source AND NEW.initiated_by IS OLD.initiated_by)
                    THEN RAISE(ABORT,'Consultation origin cannot be changed.') END; END");
        } else {
            DB::unprepared("CREATE TRIGGER consultation_origin_valid_insert BEFORE INSERT ON consultation_requests FOR EACH ROW BEGIN
                IF NOT COALESCE(({$shape}),0) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid consultation origin.'; END IF;
                IF NEW.id > 0 AND EXISTS (SELECT 1 FROM consultation_requests WHERE id=NEW.id)
                    THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Consultation origin cannot be replaced.'; END IF; END");
            DB::unprepared("CREATE TRIGGER consultation_origin_immutable_update BEFORE UPDATE ON consultation_requests FOR EACH ROW BEGIN
                IF NOT ((BINARY NEW.initiation_source <=> BINARY OLD.initiation_source) AND (NEW.initiated_by <=> OLD.initiated_by))
                    THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Consultation origin cannot be changed.'; END IF; END");
        }
    }

    public function down(): void
    {
        if (DB::table('consultation_requests')->whereNotNull('initiation_source')->orWhereNotNull('initiated_by')->exists())
            throw new RuntimeException('Consultation origin history cannot be discarded. Apply a forward fix.');
        DB::unprepared('DROP TRIGGER consultation_origin_valid_insert');
        DB::unprepared('DROP TRIGGER consultation_origin_immutable_update');
        if (DB::getDriverName()==='sqlite') {
            DB::statement('ALTER TABLE consultation_requests DROP COLUMN initiated_by');
            DB::statement('ALTER TABLE consultation_requests DROP COLUMN initiation_source');
        } else {
            Schema::table('consultation_requests',function(Blueprint $table): void {
                $table->dropForeign('consultation_origin_author_foreign');
                $table->dropColumn(['initiated_by','initiation_source']);
            });
        }
    }
};
