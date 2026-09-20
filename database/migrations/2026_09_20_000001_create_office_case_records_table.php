<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('office_case_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_case_id')->constrained('consultation_cases')->restrictOnDelete();
            $table->foreignId('referral_id')->nullable()->constrained('referrals')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('record_type', 30);
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            foreach (['title','private_details','student_summary','staff_summary','private_result','private_reason'] as $field) {
                $table->longText($field)->nullable();
            }
            $table->string('outcome', 40);
            $table->date('recorded_on');
            $table->date('follow_up_on')->nullable();
            foreach (['published','completed','cancelled'] as $state) {
                $table->timestamp($state.'_at')->nullable();
                $table->foreignId($state.'_by')->nullable()->constrained('users')->restrictOnDelete();
            }
            $table->timestamps();
            $table->index(['consultation_case_id','status']);
            $table->index(['referral_id','status']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE UNIQUE INDEX office_records_one_unfinished ON office_case_records (consultation_case_id,record_type,coalesce(referral_id,0)) WHERE status IN ('draft','published')");
            DB::unprepared("CREATE TRIGGER office_records_no_delete BEFORE DELETE ON office_case_records BEGIN SELECT RAISE(ABORT, 'Office record history cannot be deleted.'); END");
            DB::unprepared("CREATE TRIGGER office_records_no_replace BEFORE INSERT ON office_case_records WHEN NEW.id > 0 AND EXISTS(SELECT 1 FROM office_case_records WHERE id=NEW.id) BEGIN SELECT RAISE(ABORT, 'Office record history cannot be replaced.'); END");
            // SQLite REPLACE may bypass delete triggers when recursive_triggers is disabled.
            DB::unprepared("CREATE TRIGGER office_records_no_context_replace BEFORE INSERT ON office_case_records WHEN NEW.status IN ('draft','published') AND EXISTS(SELECT 1 FROM office_case_records WHERE consultation_case_id=NEW.consultation_case_id AND record_type=NEW.record_type AND coalesce(referral_id,0)=coalesce(NEW.referral_id,0) AND status IN ('draft','published')) BEGIN SELECT RAISE(ABORT, 'Unfinished office record history cannot be replaced.'); END");
            DB::unprepared("CREATE TRIGGER office_records_context_immutable BEFORE UPDATE ON office_case_records WHEN NEW.id IS NOT OLD.id OR NEW.consultation_case_id IS NOT OLD.consultation_case_id OR NEW.referral_id IS NOT OLD.referral_id OR NEW.record_type IS NOT OLD.record_type OR NEW.created_by IS NOT OLD.created_by BEGIN SELECT RAISE(ABORT, 'Office record identity cannot be changed.'); END");
            DB::unprepared("CREATE TRIGGER office_records_no_update_replace BEFORE UPDATE ON office_case_records WHEN NEW.status IN ('draft','published') AND EXISTS(SELECT 1 FROM office_case_records WHERE id<>OLD.id AND consultation_case_id=NEW.consultation_case_id AND record_type=NEW.record_type AND coalesce(referral_id,0)=coalesce(NEW.referral_id,0) AND status IN ('draft','published')) BEGIN SELECT RAISE(ABORT, 'Unfinished office record history cannot be replaced.'); END");
        }
    }

    public function down(): void { Schema::dropIfExists('office_case_records'); }
};
