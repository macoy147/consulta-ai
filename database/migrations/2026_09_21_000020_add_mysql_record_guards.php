<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;

        // MySQL DDL is not transactional. Reject conflicting existing data before adding guards.
        $duplicatePlan = DB::table('case_action_plans')->selectRaw('1')->whereIn('status', ['draft', 'published'])
            ->groupBy('consultation_case_id')->havingRaw('COUNT(*) > 1')->exists();
        $duplicateOffice = DB::table('office_case_records')->selectRaw('1')->whereIn('status', ['draft', 'published'])
            ->groupBy('consultation_case_id', 'record_type')->groupByRaw('COALESCE(referral_id, 0)')
            ->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicatePlan || $duplicateOffice) {
            throw new RuntimeException('Unfinished record conflicts require review before installing database guards.');
        }

        // Older MariaDB servers implicitly make the first TIMESTAMP auto-update.
        // Explicit insert defaults prevent unrelated edits from rewriting historical event times.
        foreach (['consultation_requests'=>'submitted_at','consultation_cases'=>'opened_at','referrals'=>'referred_at',
            'case_events'=>'occurred_at','system_notifications'=>'delivered_at','audit_logs'=>'occurred_at'] as $table=>$column) {
            DB::statement("ALTER TABLE `{$table}` MODIFY COLUMN `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
        }

        // Nullable generated keys reproduce SQLite partial unique indexes without changing existing values.
        if (!Schema::hasColumn('case_action_plans', 'unfinished_case_key')) {
            DB::statement("ALTER TABLE case_action_plans
                ADD COLUMN unfinished_case_key BIGINT UNSIGNED GENERATED ALWAYS AS
                    (CASE WHEN status IN ('draft','published') THEN consultation_case_id ELSE NULL END) STORED,
                ADD UNIQUE INDEX case_action_plans_one_unfinished (unfinished_case_key)");
        }
        if (!Schema::hasColumn('office_case_records', 'unfinished_case_key')) {
            DB::statement("ALTER TABLE office_case_records
                ADD COLUMN unfinished_case_key BIGINT UNSIGNED GENERATED ALWAYS AS
                    (CASE WHEN status IN ('draft','published') THEN consultation_case_id ELSE NULL END) STORED,
                ADD COLUMN unfinished_referral_key BIGINT UNSIGNED GENERATED ALWAYS AS
                    (CASE WHEN status IN ('draft','published') THEN COALESCE(referral_id,0) ELSE NULL END) STORED,
                ADD UNIQUE INDEX office_records_one_unfinished (unfinished_case_key,record_type,unfinished_referral_key)");
        }

        $this->trigger('audit_logs_no_update', 'BEFORE UPDATE ON audit_logs', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit records cannot be changed.'");
        $this->trigger('audit_logs_no_delete', 'BEFORE DELETE ON audit_logs', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit records cannot be deleted.'");
        $this->trigger('audit_logs_no_replace', 'BEFORE INSERT ON audit_logs', "BEGIN
            IF NEW.id > 0 AND EXISTS (SELECT 1 FROM audit_logs WHERE id=NEW.id) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit records cannot be replaced.';
            END IF;
        END");
        // Unlike SQLite's default REPLACE mode, MySQL/MariaDB REPLACE fires DELETE triggers.
        $this->trigger('case_action_plans_no_delete', 'BEFORE DELETE ON case_action_plans', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Action plan history cannot be deleted.'");
        $this->trigger('case_action_plan_items_no_delete', 'BEFORE DELETE ON case_action_plan_items', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Action plan history cannot be deleted.'");
        $this->trigger('office_records_no_delete', 'BEFORE DELETE ON office_case_records', "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Office record history cannot be deleted.'");
        $this->trigger('office_records_no_replace', 'BEFORE INSERT ON office_case_records', "BEGIN
            IF NEW.id > 0 AND EXISTS (SELECT 1 FROM office_case_records WHERE id=NEW.id) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Office record history cannot be replaced.';
            END IF;
            IF NEW.status IN ('draft','published') AND EXISTS (
                SELECT 1 FROM office_case_records WHERE consultation_case_id=NEW.consultation_case_id
                AND record_type=NEW.record_type AND (referral_id <=> NEW.referral_id) AND status IN ('draft','published')
            ) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unfinished office record history cannot be replaced.';
            END IF;
        END");
        $this->trigger('office_records_context_immutable', 'BEFORE UPDATE ON office_case_records', "BEGIN
            IF NOT (NEW.id <=> OLD.id) OR NOT (NEW.consultation_case_id <=> OLD.consultation_case_id)
                OR NOT (NEW.referral_id <=> OLD.referral_id) OR NOT (BINARY NEW.record_type <=> BINARY OLD.record_type)
                OR NOT (NEW.created_by <=> OLD.created_by) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Office record identity cannot be changed.';
            END IF;
        END");
    }

    private function trigger(string $name, string $event, string $body): void
    {
        // A failed deployment can resume without removing guards already installed successfully.
        $exists = DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA = DATABASE()')->where('TRIGGER_NAME', $name)->exists();
        if (!$exists) DB::unprepared("CREATE TRIGGER {$name} {$event} FOR EACH ROW {$body}");
    }

    public function down(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) return;
        // Keep explicit historical timestamp defaults: reintroducing implicit ON UPDATE would corrupt history.
        foreach (['audit_logs_no_update','audit_logs_no_delete','audit_logs_no_replace','case_action_plans_no_delete',
            'case_action_plan_items_no_delete','office_records_no_delete','office_records_no_replace','office_records_context_immutable'] as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }
        if (Schema::hasColumn('office_case_records', 'unfinished_case_key')) {
            DB::statement('ALTER TABLE office_case_records DROP INDEX office_records_one_unfinished, DROP COLUMN unfinished_case_key, DROP COLUMN unfinished_referral_key');
        }
        if (Schema::hasColumn('case_action_plans', 'unfinished_case_key')) {
            DB::statement('ALTER TABLE case_action_plans DROP INDEX case_action_plans_one_unfinished, DROP COLUMN unfinished_case_key');
        }
    }
};
