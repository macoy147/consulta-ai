<?php
// Fixture-only recovery exercise. Never accepts a working database or private storage.
declare(strict_types=1);

use App\Http\Controllers\{StudyLoadOcrController, TeachingLoadOcrController};
use App\Models\{AppointmentSchedule, CaseActionPlan, ConsultationCase, OfficeCaseRecord, Referral, SystemNotification, User};
use App\Services\{ActionPlanService, CaseLifecycleService, OfficeRecordService};
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Artisan, DB, Storage};

require dirname(__DIR__, 2).'/vendor/autoload.php';
$root = str_replace('\\', '/', (string) getenv('RECOVERY_ROOT'));
$mode = $argv[1] ?? '';
$stage = getenv('RECOVERY_STAGE');
$allowedRoot = str_replace('\\', '/', dirname(__DIR__, 6)).'/.tmp/recovery-20260921/';
if (getenv('RECOVERY_DISPOSABLE') !== '1' || !in_array($stage, ['source', 'restored'], true)
    || !str_starts_with($root.'/', $allowedRoot) || !is_dir($root) || !preg_match('~^run-[a-z0-9-]+$~', basename($root))) {
    fwrite(STDERR, "A new disposable recovery fixture is required.\n"); exit(2);
}
$expectedDb = $root.'/'.$stage.'/database.sqlite';
$expectedStorage = $root.'/'.$stage.'/storage';
if (str_replace('\\', '/', (string) getenv('DB_DATABASE')) !== $expectedDb
    || str_replace('\\', '/', (string) getenv('LARAVEL_STORAGE_PATH')) !== $expectedStorage
    || getenv('DB_CONNECTION') !== 'sqlite' || getenv('APP_ENV') !== 'testing') {
    fwrite(STDERR, "Fixture isolation checks failed.\n"); exit(2);
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (str_replace('\\', '/', config('database.connections.sqlite.database')) !== $expectedDb
    || str_replace('\\', '/', storage_path()) !== $expectedStorage || app()->environment() !== 'testing') {
    fwrite(STDERR, "Loaded application isolation checks failed.\n"); exit(2);
}
function ensure(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
function jsonFile(string $file, array $value): void { file_put_contents($file, json_encode($value, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)); }
function metadata(): array {
    $tables = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
    $contents = [];
    foreach ($tables as $table) {
        $rows = DB::table($table->name)->get()->map(fn ($row) => (array) $row)->all();
        usort($rows, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
        $contents[$table->name] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
    }
    $schema = DB::select("SELECT type,name,tbl_name,sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type,name");
    $files = [];
    foreach (Storage::disk('local')->allFiles() as $file) $files[$file] = hash_file('sha256', Storage::disk('local')->path($file));
    ksort($files);
    return ['tables' => $contents, 'schema_sha256' => hash('sha256', json_encode($schema)),
        'appointment_instants' => DB::table('appointments')->orderBy('id')->get(['id','scheduled_start','scheduled_end','student_confirmed_at'])->all(),
        'private_files' => $files];
}
function draft(User $owner, bool $faculty): void {
    $fields = $faculty ? ['faculty_name' => 'Recovery Faculty Marker', 'faculty_id' => $owner->institutional_id]
        : ['student_name' => 'Recovery Student Marker', 'student_id' => $owner->institutional_id];
    $data = ['fields' => $fields, 'subjects' => [['edp_code' => '99100', 'subject_code' => 'TEST 101', 'units' => '3']],
        'raw_text' => $faculty ? 'Fictional faculty recovery OCR marker' : 'Fictional student recovery OCR marker',
        'is_sample' => true, 'reader' => 'tesseract', 'review_confirmed' => true];
    $request = Request::create('/fixture/draft', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data));
    $request->setUserResolver(fn () => $owner);
    $controller = $faculty ? app(TeachingLoadOcrController::class) : app(StudyLoadOcrController::class);
    ensure($controller->saveDraft($request)->getStatusCode() === 200, 'Fictional OCR draft creation failed.');
}
try {
    if ($mode === 'prepare') {
        ensure($stage === 'source' && filesize($expectedDb) === 0, 'Source must be new and empty.');
        ensure(Artisan::call('migrate', ['--force' => true]) === 0, 'Fixture migration failed.');
        Artisan::call('db:seed', ['--class' => Database\Seeders\ConsultaDemoSeeder::class, '--force' => true]);
        $student = User::where('email', 'student@consulta.ai')->sole();
        $faculty = User::where('email', 'faculty@consulta.ai')->sole();
        $dean = User::where('email', 'dean@consulta.ai')->sole();
        $guidance = User::where('email', 'guidance@consulta.ai')->sole();
        $case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->sole();
        $today = SchoolTime::today()->toDateString();
        $plan = app(ActionPlanService::class)->createDraft($case, $faculty, ['title' => 'Recovery current-key plan marker',
            'items' => [['text' => 'Recovery current-key task marker', 'due_on' => $today]]]);
        $plan = app(ActionPlanService::class)->publish($plan, $faculty, $plan->revision);
        $previous = config('app.previous_keys')[0] ?? '';
        ensure(str_starts_with($previous, 'base64:'), 'A fixture previous key is required.');
        Model::encryptUsing(new Encrypter(base64_decode(substr($previous, 7)), config('app.cipher')));
        try {
            $office = app(OfficeRecordService::class)->createDraft($case, $dean, ['record_type' => 'dean_decision',
                'title' => 'Recovery previous-key office marker', 'outcome' => 'approved', 'recorded_on' => $today,
                'private_details' => 'Recovery previous-key private details marker']);
        } finally { Model::encryptUsing(null); }
        $referral = Referral::create(['referral_number' => 'RECOVERY-REF-001', 'consultation_case_id' => $case->id,
            'referred_by' => $faculty->id, 'target_role' => 'guidance_sao', 'target_user_id' => $guidance->id,
            'target_office' => 'Guidance', 'reason' => 'Fictional recovery referral',
            'minimum_necessary_summary' => 'Recovery encrypted referral marker', 'status' => 'accepted', 'referred_at' => now()]);
        $followUp = app(OfficeRecordService::class)->createDraft($case, $guidance, ['record_type' => 'guidance_intervention',
            'referral_id' => $referral->id, 'title' => 'Recovery current-key follow-up marker', 'outcome' => 'follow_up_planned',
            'recorded_on' => $today, 'follow_up_on' => $today, 'private_details' => 'Recovery guidance private marker']);
        $followUp = app(OfficeRecordService::class)->publish($followUp, $guidance, $followUp->revision);
        $appointment = AppointmentSchedule::create(['consultation_case_id' => $case->id, 'student_id' => $student->id,
            'meeting_number' => 1,
            'provider_user_id' => $faculty->id, 'scheduled_start' => now('UTC')->addHours(2)->startOfMinute(),
            'scheduled_end' => now('UTC')->addHours(2)->startOfMinute()->addMinutes(30), 'mode' => 'Face-to-face',
            'location_or_link' => 'Fictional recovery room', 'status' => 'pending_student_confirmation', 'proposed_by' => $faculty->id]);
        $case->request->update(['request_status' => 'schedule_proposed']);
        $case->update(['current_appointment_id' => $appointment->id]);
        app(CaseLifecycleService::class)->confirm($appointment, $student, $appointment->revision);
        draft($student, false);
        draft($faculty, true);
        $fixture = ['case_id' => $case->id, 'plan_id' => $plan->id, 'office_id' => $office->id, 'follow_up_id' => $followUp->id,
            'referral_id' => $referral->id, 'student_id' => $student->id, 'faculty_id' => $faculty->id,
            'expected_due_reminders' => 5, 'fictional_only' => true];
        jsonFile($root.'/fixture.json', $fixture);
        ensure(!str_contains(json_encode(DB::table('case_action_plans')->get()), 'Recovery current-key plan marker'), 'Plan was not encrypted.');
        ensure(!str_contains(json_encode(DB::table('office_case_records')->get()), 'Recovery previous-key private details marker'), 'Office record was not encrypted.');
        echo json_encode(['prepared' => true, 'encrypted_records' => true, 'private_drafts' => 2])."\n";
    } elseif ($mode === 'snapshot') {
        ensure($stage === 'source', 'Only the fictional source can be backed up.');
        $destination = $root.'/backup/database.sqlite';
        ensure(!file_exists($destination), 'Refusing to overwrite a backup.');
        $before = metadata();
        DB::statement('VACUUM INTO '.DB::getPdo()->quote($destination));
        jsonFile($root.'/backup/manifest.json', $before + ['database_sha256' => hash_file('sha256', $destination), 'fictional_only' => true]);
        echo json_encode(['consistent_snapshot_created' => true, 'tables' => count($before['tables']), 'private_files' => count($before['private_files'])])."\n";
    } elseif ($mode === 'verify') {
        ensure($stage === 'restored', 'Verification requires a separate restored fixture.');
        $manifest = json_decode(file_get_contents($root.'/backup/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $now = json_decode(json_encode(metadata()), true);
        foreach (['tables', 'schema_sha256', 'appointment_instants', 'private_files'] as $field) ensure($now[$field] === $manifest[$field], 'Restored '.$field.' does not match.');
        ensure(hash_file('sha256', $expectedDb) === $manifest['database_sha256'], 'Restored database bytes differ before application use.');
        $fixture = json_decode(file_get_contents($root.'/fixture.json'), true, flags: JSON_THROW_ON_ERROR);
        ensure(CaseActionPlan::findOrFail($fixture['plan_id'])->title === 'Recovery current-key plan marker', 'Current-key plan decryption failed.');
        ensure(CaseActionPlan::findOrFail($fixture['plan_id'])->items()->firstOrFail()->text === 'Recovery current-key task marker', 'Task decryption failed.');
        ensure(OfficeCaseRecord::findOrFail($fixture['office_id'])->private_details === 'Recovery previous-key private details marker', 'Previous-key office decryption failed.');
        ensure(OfficeCaseRecord::findOrFail($fixture['follow_up_id'])->private_details === 'Recovery guidance private marker', 'Current-key office decryption failed.');
        ensure(Referral::findOrFail($fixture['referral_id'])->minimum_necessary_summary === 'Recovery encrypted referral marker', 'Referral decryption failed.');
        ensure(DB::selectOne('PRAGMA integrity_check')->integrity_check === 'ok', 'Integrity check failed.');
        ensure(DB::select('PRAGMA foreign_key_check') === [], 'Foreign key check failed.');
        $result = ['restored' => true, 'database_bytes_match' => true, 'all_table_counts_and_hashes_match' => true,
            'schema_matches' => true, 'utc_appointment_instants_match' => true, 'private_file_hashes_match' => true,
            'current_key_decryption' => true, 'previous_key_decryption' => true, 'integrity' => true, 'foreign_keys' => true,
            'tables' => count($manifest['tables']), 'private_files' => count($manifest['private_files'])];
        jsonFile($root.'/verification.json', $result);
        echo json_encode($result)."\n";
    } elseif ($mode === 'negative-previous-key') {
        ensure($stage === 'restored' && config('app.previous_keys') === [], 'Negative control must omit previous keys.');
        $fixture = json_decode(file_get_contents($root.'/fixture.json'), true, flags: JSON_THROW_ON_ERROR);
        $failed = false;
        try { OfficeCaseRecord::findOrFail($fixture['office_id'])->private_details; }
        catch (Illuminate\Contracts\Encryption\DecryptException) { $failed = true; }
        ensure($failed, 'Missing previous key did not reject decryption.');
        ensure(CaseActionPlan::findOrFail($fixture['plan_id'])->title === 'Recovery current-key plan marker', 'Current key control failed.');
        jsonFile($root.'/missing-previous-key-control.json', ['missing_previous_key_rejected' => true, 'current_key_still_valid' => true]);
        echo json_encode(['missing_previous_key_rejected' => true, 'current_key_still_valid' => true])."\n";
    } elseif (in_array($mode, ['reminders-first', 'reminders-after-restart'], true)) {
        ensure($stage === 'restored', 'Reminder rehearsal requires the restored fixture.');
        $types = ['appointment_reminder', 'action_task_reminder', 'office_follow_up_reminder'];
        $before = SystemNotification::whereIn('notification_type', $types)->count();
        ensure(Artisan::call('consulta:send-reminders') === 0, 'Reminder command failed.');
        $after = SystemNotification::whereIn('notification_type', $types)->count();
        $expected = $mode === 'reminders-first' ? 5 : 0;
        ensure($after - $before === $expected, 'Unexpected reminder count.');
        $ids = SystemNotification::whereIn('notification_type', $types)->orderBy('id')->pluck('id')->all();
        if ($mode === 'reminders-after-restart') {
            $prior = json_decode(file_get_contents($root.'/reminders-first.json'), true, flags: JSON_THROW_ON_ERROR);
            ensure($prior['ids'] === $ids, 'Reminder identity changed after restart.');
        }
        $result = ['command_succeeded' => true, 'created' => $after - $before, 'total' => $after, 'ids' => $ids];
        jsonFile($root.'/'.$mode.'.json', $result);
        echo json_encode($result)."\n";
    } else { throw new RuntimeException('Unsupported rehearsal mode.'); }
} catch (Throwable $error) {
    $safe = ['passed' => false, 'stage' => $mode, 'error_type' => get_class($error)];
    if ($error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException) $safe['check'] = $error->getMessage();
    fwrite(STDERR, json_encode($safe)."\n"); exit(1);
}
