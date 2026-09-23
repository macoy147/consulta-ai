<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql'], true)) throw new RuntimeException('Clarifications require a verified database driver.');
        if (Schema::hasTable('request_clarifications')) throw new RuntimeException('Review the clarification migration state before continuing.');
        Schema::create('request_clarifications', function (Blueprint $table) use ($driver) {
            $table->id();
            $table->foreignId('consultation_request_id')->constrained('consultation_requests')->restrictOnDelete();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->text('question');
            $table->string('status', 24)->default('awaiting_response');
            $table->text('response')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('asked_at');
            $table->dateTime('replied_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $status = $driver === 'mysql' ? 'BINARY status' : 'status';
            $table->unsignedBigInteger('pending_request_id')->nullable()
                ->storedAs("CASE WHEN {$status} = 'awaiting_response' THEN consultation_request_id ELSE NULL END");
            $table->unique('pending_request_id', 'clarification_one_pending');
            $table->index(['consultation_request_id', 'id'], 'clarification_request_history');
        });
        if ($driver === 'sqlite') $this->sqliteGuards(); else $this->mysqlGuards();
    }

    private function sqliteGuards(): void
    {
        $initial = "NEW.status = 'awaiting_response' AND typeof(NEW.revision) = 'integer' AND NEW.revision = 1
            AND length(NEW.question) > 0 AND NEW.response IS NULL AND NEW.replied_by IS NULL AND NEW.replied_at IS NULL
            AND NEW.cancelled_by IS NULL AND NEW.cancelled_at IS NULL AND NEW.cancellation_reason IS NULL";
        DB::unprepared("CREATE TRIGGER clarification_valid_insert BEFORE INSERT ON request_clarifications BEGIN
            SELECT CASE WHEN NOT ({$initial}) THEN RAISE(ABORT, 'Invalid clarification state.') END;
            SELECT CASE WHEN EXISTS (SELECT 1 FROM request_clarifications WHERE id = NEW.id)
                OR EXISTS (SELECT 1 FROM request_clarifications WHERE consultation_request_id = NEW.consultation_request_id AND status = 'awaiting_response')
                THEN RAISE(ABORT, 'Clarification history cannot be replaced.') END; END");
        $unchanged = collect(['id', 'consultation_request_id', 'asked_by', 'question', 'asked_at', 'created_at'])
            ->map(fn ($column) => "NEW.{$column} IS OLD.{$column}")->implode(' AND ');
        $terminal = $this->terminalState('NEW.', false);
        DB::unprepared("CREATE TRIGGER clarification_valid_update BEFORE UPDATE ON request_clarifications BEGIN
            SELECT CASE WHEN NOT ({$unchanged} AND OLD.status = 'awaiting_response'
                AND typeof(NEW.revision) = 'integer' AND NEW.revision = OLD.revision + 1 AND ({$terminal}))
                THEN RAISE(ABORT, 'Clarification history cannot be changed.') END; END");
        DB::unprepared("CREATE TRIGGER clarification_no_delete BEFORE DELETE ON request_clarifications BEGIN
            SELECT RAISE(ABORT, 'Clarification history cannot be deleted.'); END");
    }

    private function mysqlGuards(): void
    {
        $initial = "BINARY NEW.status = 'awaiting_response' AND NEW.revision = 1 AND CHAR_LENGTH(NEW.question) > 0
            AND NEW.response IS NULL AND NEW.replied_by IS NULL AND NEW.replied_at IS NULL
            AND NEW.cancelled_by IS NULL AND NEW.cancelled_at IS NULL AND NEW.cancellation_reason IS NULL";
        DB::unprepared("CREATE TRIGGER clarification_valid_insert BEFORE INSERT ON request_clarifications FOR EACH ROW BEGIN
            IF NOT ({$initial}) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid clarification state.'; END IF;
            IF NEW.id > 0 AND EXISTS (SELECT 1 FROM request_clarifications WHERE id = NEW.id)
                THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Clarification history cannot be replaced.'; END IF; END");
        $unchanged = collect(['id', 'consultation_request_id', 'asked_by', 'asked_at', 'created_at'])
            ->map(fn ($column) => "(NEW.{$column} <=> OLD.{$column})")->implode(' AND ').' AND (BINARY NEW.question <=> BINARY OLD.question)';
        $terminal = $this->terminalState('NEW.', true);
        DB::unprepared("CREATE TRIGGER clarification_valid_update BEFORE UPDATE ON request_clarifications FOR EACH ROW BEGIN
            IF NOT ({$unchanged} AND BINARY OLD.status = 'awaiting_response' AND NEW.revision = OLD.revision + 1 AND ({$terminal}))
                THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Clarification history cannot be changed.'; END IF; END");
        DB::unprepared("CREATE TRIGGER clarification_no_delete BEFORE DELETE ON request_clarifications FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Clarification history cannot be deleted.'");
    }

    private function terminalState(string $p, bool $mysql): string
    {
        $state = ($mysql ? 'BINARY ' : '').$p.'status';
        return "({$state} = 'answered' AND {$p}response IS NOT NULL AND LENGTH({$p}response) > 0
            AND {$p}replied_by IS NOT NULL AND {$p}replied_at IS NOT NULL AND {$p}replied_at >= {$p}asked_at
            AND {$p}cancelled_by IS NULL AND {$p}cancelled_at IS NULL AND {$p}cancellation_reason IS NULL)
            OR ({$state} = 'cancelled' AND {$p}response IS NULL AND {$p}replied_by IS NULL AND {$p}replied_at IS NULL
            AND {$p}cancelled_by IS NOT NULL AND {$p}cancelled_at IS NOT NULL AND {$p}cancelled_at >= {$p}asked_at
            AND {$p}cancellation_reason IS NOT NULL AND LENGTH({$p}cancellation_reason) > 0)";
    }

    public function down(): void
    {
        if (DB::table('request_clarifications')->exists()) throw new RuntimeException('Clarification history cannot be discarded. Apply a forward fix.');
        Schema::drop('request_clarifications');
    }
};
