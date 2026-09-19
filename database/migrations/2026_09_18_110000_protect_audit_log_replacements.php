<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER IF NOT EXISTS audit_logs_no_replace BEFORE INSERT ON audit_logs WHEN EXISTS (SELECT 1 FROM audit_logs WHERE id = NEW.id) BEGIN SELECT RAISE(ABORT, 'Audit records cannot be replaced.'); END");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_no_replace');
    }
};
