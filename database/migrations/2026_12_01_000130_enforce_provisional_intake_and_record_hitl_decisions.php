<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        // No backfill: existing evidence and human decisions retain their original values.
        $triggers = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'trigger' AND tbl_name IN ('consultation_requests', 'consultation_cases')") : [];
        foreach (['consultation_requests', 'consultation_cases'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('priority', 20)->nullable()->default(null)->change());
        }
        // SQLite column changes can rebuild a table. Preserve its existing guards exactly.
        foreach ($triggers as $trigger) {
            if (! DB::selectOne("SELECT name FROM sqlite_master WHERE type = 'trigger' AND name = ?", [$trigger->name])) DB::unprepared($trigger->sql);
        }
        Schema::create('hitl_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 30);
            $table->string('input_sha256', 64);
            $table->longText('payload'); // Encrypted evidence, disposition and before/after values.
            $table->timestamp('created_at');
            $table->index(['consultation_request_id', 'kind']);
        });
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER hitl_records_no_update BEFORE UPDATE ON hitl_records BEGIN SELECT RAISE(ABORT, 'HITL history cannot be changed.'); END");
            DB::unprepared("CREATE TRIGGER hitl_records_no_delete BEFORE DELETE ON hitl_records BEGIN SELECT RAISE(ABORT, 'HITL history cannot be deleted.'); END");
            DB::unprepared("CREATE TRIGGER hitl_records_no_replace BEFORE INSERT ON hitl_records WHEN EXISTS (SELECT 1 FROM hitl_records WHERE id = NEW.id) BEGIN SELECT RAISE(ABORT, 'HITL history cannot be replaced.'); END");
        } elseif (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::unprepared("CREATE TRIGGER hitl_records_no_update BEFORE UPDATE ON hitl_records FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'HITL history cannot be changed.'");
            DB::unprepared("CREATE TRIGGER hitl_records_no_delete BEFORE DELETE ON hitl_records FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'HITL history cannot be deleted.'");
            DB::unprepared("CREATE TRIGGER hitl_records_no_replace BEFORE INSERT ON hitl_records FOR EACH ROW BEGIN IF NEW.id > 0 AND EXISTS (SELECT 1 FROM hitl_records WHERE id = NEW.id) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'HITL history cannot be replaced.'; END IF; END");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('HITL evidence and provisional values require a reviewed forward migration; automatic rollback is unavailable.');
    }
};
