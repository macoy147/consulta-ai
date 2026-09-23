<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule, ConsultationCase, FacultyAssignment, User};
use App\Services\{ActionPlanService, CaseLifecycleService};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan, DB, Schema};

require __DIR__.'/bootstrap.php';
try {
    $fixture = facultyImportFixture($argv[1] ?? '', $argv[2] ?? null);
    facultyImportCheck(!Schema::hasTable('users') || DB::table('users')->count() === 0, 'Use an empty disposable fixture.');
    facultyImportCheck(Artisan::call('migrate', ['--force' => true]) === 0, 'Baseline migration failed.');
    $migration = require $fixture['app_root'].'/database/migrations/2026_09_24_000080_add_faculty_assignment_verification.php';
    $columns = ['source_reference', 'verified_by', 'verified_at', 'verified_schedule_revision'];
    $migration->down();
    facultyImportCheck(!Schema::hasColumn('faculty_assignments', 'verified_at'), 'Pre-upgrade verification columns remain.');
    facultyImportCheck(Artisan::call('db:seed', ['--class' => Database\Seeders\ConsultaDemoSeeder::class, '--force' => true]) === 0, 'Fictional seed failed.');
    $faculty = User::where('email', 'faculty@consulta.ai')->sole(); $student = User::where('email', 'student@consulta.ai')->sole();
    $admin = User::where('email', 'admin@consulta.ai')->sole(); $case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->sole();
    $start = now('UTC')->subDays(2);
    $meeting = AppointmentSchedule::create(['consultation_case_id' => $case->id, 'meeting_number' => 1, 'revision' => 4,
        'student_id' => $student->id, 'provider_user_id' => $faculty->id, 'proposed_by' => $faculty->id, 'status' => 'completed',
        'scheduled_start' => $start, 'scheduled_end' => $start->copy()->addMinutes(30), 'mode' => 'Face-to-face',
        'location_or_link' => 'Fictional Faculty migration room', 'student_confirmed_at' => $start->copy()->subDay(), 'completed_at' => $start->copy()->addMinutes(30)]);
    $case->update(['current_appointment_id' => $meeting->id]);
    app(CaseLifecycleService::class)->record($case->request, $case, $meeting, $faculty, 'appointment_proposed', 'Fictional Faculty migration event', [], visibility: 'student_visible');
    $plan = app(ActionPlanService::class)->createDraft($case->fresh(), $faculty, ['title' => 'Faculty migration encrypted plan',
        'items' => [['text' => 'Faculty migration encrypted task', 'due_on' => SchoolTime::today()->addDay()->toDateString()]]]);
    DB::table('system_notifications')->whereNotNull('case_event_id')->update(['read_at' => now()]);
    $tables = Schema::getTableListing(null, false); sort($tables);
    $snapshot = function () use ($tables, $columns): array {
        $result = [];
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(fn ($row) => $table === 'faculty_assignments' ? array_diff_key((array) $row, array_flip($columns)) : (array) $row)->all();
            usort($rows, fn ($left, $right) => strcmp(json_encode($left), json_encode($right)));
            $result[$table] = ['count' => count($rows), 'hash' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
        }
        return $result;
    };
    $triggers = fn () => $fixture['driver'] === 'sqlite' ? DB::select("SELECT name,sql FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $before = $snapshot(); $beforeTriggers = $triggers();
    facultyImportWrite($fixture['directory'].'/before-000080.json', ['tables'=>$before, 'triggers'=>$beforeTriggers]);
    facultyImportCheck(FacultyAssignment::count() > 0, 'A populated assignment fixture is required.');
    $migration->up();
    facultyImportCheck($before === $snapshot(), 'Additive upgrade changed original values.');
    foreach ($columns as $column) facultyImportCheck(DB::table('faculty_assignments')->whereNotNull($column)->count() === 0, 'Legacy assignment incorrectly acquired provenance.');
    facultyImportCheck(count(Schema::getTableListing(null, false)) === count($tables), 'Unexpected new table.');
    facultyImportCheck(json_encode($beforeTriggers) === json_encode($triggers()), 'Existing record guards changed.');
    facultyImportCheck($plan->fresh()->title === 'Faculty migration encrypted plan', 'Encrypted history cannot be decrypted.');
    $migration->down(); facultyImportCheck(!Schema::hasColumn('faculty_assignments', 'verified_at') && $before === $snapshot(), 'Empty rollback changed records.');
    $migration->up(); facultyImportCheck($before === $snapshot(), 'Repeated empty upgrade changed records.');
    $assignment = FacultyAssignment::orderBy('id')->firstOrFail();
    DB::table('faculty_assignments')->where('id', $assignment->id)->update(['source_reference' => 'Fictional source TEST-FAC-MIGRATION',
        'verified_by' => $admin->id, 'verified_at' => '2026-09-24 01:02:03', 'verified_schedule_revision' => 7]);
    $original = $assignment->fresh()->getAttributes();
    foreach ([['verified_schedule_revision' => 0], ['verified_schedule_revision' => -1], ['verified_by' => 99999999]] as $invalid) {
        $rejected = false;
        try { DB::table('faculty_assignments')->where('id', $assignment->id)->update($invalid); } catch (Illuminate\Database\QueryException $error) {
            $codes = $fixture['driver'] === 'sqlite' ? [19] : (array_key_exists('verified_by', $invalid) ? [1216, 1452] : [3819, 4025, 1264]);
            facultyImportCheck(in_array((int) ($error->errorInfo[1] ?? 0), $codes, true), 'Guard check failed for an unrelated SQL reason ('.(int) ($error->errorInfo[1] ?? 0).').');
            $rejected = true;
        }
        facultyImportCheck($rejected && $assignment->fresh()->getAttributes() === $original, 'Verification revision or reviewer foreign-key guard failed.');
    }
    $rejected = false;
    try { $migration->down(); } catch (RuntimeException) { $rejected = true; }
    facultyImportCheck($rejected && Schema::hasColumn('faculty_assignments', 'verified_at') && $assignment->fresh()->getAttributes() === $original, 'History rollback was not refused.');
    facultyImportCheck($before === $snapshot(), 'Provenance checks altered original data.');
    facultyImportCheck(json_encode($beforeTriggers) === json_encode($triggers()), 'Record guards changed after rollback checks.');
    if ($fixture['driver'] === 'sqlite') {
        facultyImportCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check === 'ok', 'SQLite integrity failed.');
        facultyImportCheck(DB::select('PRAGMA foreign_key_check') === [], 'SQLite foreign-key integrity failed.');
    }
    $result = ['passed'=>true, 'engine' => $fixture['driver'] === 'sqlite' ? DB::selectOne('SELECT sqlite_version() AS version')->version : DB::selectOne('SELECT VERSION() AS version')->version,
        'original_tables_preserved' => count($tables), 'new_tables' => 0, 'nullable_columns' => 4, 'triggers_preserved' => count($beforeTriggers),
        'legacy_provenance_null' => true, 'encrypted_history_decrypts' => true, 'utc_history_read_state_preserved' => true,
        'safe_empty_rollback' => true, 'history_rollback_refused' => true, 'positive_revision_constraint' => true, 'reviewer_foreign_key' => true, 'fictional_only' => true];
    facultyImportWrite($fixture['directory'].'/migration-result.json', $result);
    echo json_encode($result).PHP_EOL;
    if ($fixture['driver'] === 'mysql') {
        facultyImportCheck(Artisan::call('migrate:fresh', ['--force' => true]) === 0, 'Disposable cleanup failed.');
        facultyImportCheck(DB::table('users')->count() === 0 && Schema::hasColumn('faculty_assignments', 'verified_at'), 'Disposable cleanup state is unexpected.');
    }
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['passed' => false, 'error_type' => get_class($error),
        'check' => $error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Faculty migration fixture check failed.']).PHP_EOL);
    exit(1);
}
