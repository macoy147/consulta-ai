<?php

// Only this development copy may be upgraded; never connect this helper to MySQL.
define('CONSULTA_SQLITE_UPGRADE', true);
require __DIR__.'/verify-development.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

// Compare every pre-existing application column, including encrypted records and
// notification read state. Added columns are checked separately below.
$originalColumns = [];
foreach (DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name <> 'migrations' ORDER BY name") as $table) {
    $originalColumns[$table->name] = Schema::getColumnListing($table->name);
}
$rowHashes = static function (PDO $pdo) use ($originalColumns): array {
    $quote = static fn (string $name) => '"'.str_replace('"', '""', $name).'"';
    $result = [];
    foreach ($originalColumns as $table => $columns) {
        $rows = $pdo->query('SELECT '.implode(',', array_map($quote, $columns)).' FROM '.$quote($table))->fetchAll(PDO::FETCH_ASSOC);
        $encoded = array_map(static fn ($row) => json_encode($row, JSON_THROW_ON_ERROR), $rows);
        sort($encoded, SORT_STRING);
        $result[$table] = ['count'=>count($rows), 'sha256'=>hash('sha256', implode("\n", $encoded))];
    }
    return $result;
};
$pdo = DB::connection()->getPdo();
$beforeRows = $rowHashes($pdo);
$triggers = fn () => DB::table('sqlite_master')->where('type', 'trigger')->orderBy('name')->pluck('sql', 'name')->all();
$beforeTriggers = $triggers();
$privateDrafts = static function (): array {
    $disk = Storage::disk('local');
    $hashes = [];
    foreach ($disk->allFiles('ocr') as $path) $hashes[$path] = hash_file('sha256', $disk->path($path));
    ksort($hashes);
    return $hashes;
};
$beforeDrafts = $privateDrafts();
$hadAppointmentHead = Schema::hasColumn('consultation_cases', 'current_appointment_id');
$hadClassMeetings = Schema::hasTable('class_offering_meetings');
$hadEnrollmentRevision = Schema::hasColumn('study_loads', 'enrollment_revision');
$hadStudentAdvisers = Schema::hasTable('student_adviser_assignments');
$hadClarifications = Schema::hasTable('request_clarifications');
$hadFacultyVerification = Schema::hasColumn('faculty_assignments', 'verified_at');
$hadConsultationOrigin = Schema::hasColumn('consultation_requests', 'initiation_source');
$hadSchedulingPolicy = Schema::hasTable('scheduling_policies');

$tables = ['users','subjects','academic_terms','study_loads','staff_profiles','student_profiles',
    'class_offerings','faculty_assignments','concern_categories','study_load_items','consultation_requests',
    'availability_slots','consultation_cases','routing_decisions','ai_assessments','referrals','appointments','case_notes'];
$counts = fn () => collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all();
$before = $counts();
$appointmentInstants = fn () => hash('sha256', DB::table('appointments')->orderBy('id')
    ->get(['id','scheduled_start','scheduled_end'])->toJson());
$beforeInstants = $appointmentInstants();
$directory = storage_path('app/private/development-backups');
if (! is_dir($directory)) mkdir($directory, 0700, true);
$backup = $directory.'/before-migration-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sqlite';
DB::connection()->getPdo()->prepare('VACUUM INTO ?')->execute([$backup]);
$backupPdo = new PDO('sqlite:'.$backup, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($rowHashes($backupPdo) !== $beforeRows || $backupPdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok'
    || $backupPdo->query('PRAGMA foreign_key_check')->fetchAll()) {
    fwrite(STDERR, "Backup verification failed; no migration was started.\n");
    exit(1);
}
$backupPdo = null;
$status = Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]);
echo Artisan::output();
if ($status !== 0) {
    fwrite(STDERR, "Migration failed. The local backup has been retained.\n");
    exit($status);
}
if ($before !== $counts()) {
    fwrite(STDERR, "Core record counts changed during upgrade; review the retained backup before continuing.\n");
    exit(1);
}
if ($beforeInstants !== $appointmentInstants()) {
    fwrite(STDERR, "Appointment instants changed during upgrade; review the retained backup.\n");
    exit(1);
}
if ($rowHashes($pdo) !== $beforeRows || $privateDrafts() !== $beforeDrafts) {
    fwrite(STDERR, "Existing record contents or private OCR files changed. Review the retained backup.\n");
    exit(1);
}
foreach ($beforeTriggers as $name => $sql) {
    if (($triggers()[$name] ?? null) !== $sql) {
        fwrite(STDERR, "An existing history trigger changed. Review the retained backup.\n");
        exit(1);
    }
}
if (Schema::hasColumn('consultation_cases', 'current_appointment_id')) {
    $invalid = DB::table('consultation_cases as c')->leftJoin('appointments as a', 'a.id', '=', 'c.current_appointment_id')
        ->whereNotNull('c.current_appointment_id')->where(fn ($q) => $q->whereNull('a.id')->orWhereColumn('a.consultation_case_id', '!=', 'c.id'))->exists();
    $missing = DB::table('consultation_cases as c')->whereNull('c.current_appointment_id')
        ->whereExists(fn ($q) => $q->selectRaw('1')->from('appointments as a')->whereColumn('a.consultation_case_id', 'c.id'))->exists();
    if ($invalid || $missing || (!$hadAppointmentHead && DB::table('appointments')->where('meeting_number', '!=', 1)->exists())) {
        fwrite(STDERR, "Appointment history/backfill verification failed. Review the retained backup.\n");
        exit(1);
    }
}
if (Schema::hasTable('class_offering_meetings') && !$hadClassMeetings) {
    foreach (DB::table('class_offerings')->orderBy('id')->get() as $offering) {
        $blocks = DB::table('class_offering_meetings')->where('class_offering_id', $offering->id)->get();
        $valid = $blocks->count() === 1 && (int) $blocks->first()->position === 1 && (int) $offering->schedule_revision === 1;
        foreach (['day_of_week','start_time','end_time','room_or_link','delivery_mode','created_at','updated_at'] as $column) {
            $valid = $valid && $blocks->first()?->$column === $offering->$column;
        }
        if (!$valid) {
            fwrite(STDERR, "Class meeting backfill differs from its original record. Review the retained backup.\n");
            exit(1);
        }
    }
}
if (Schema::hasColumn('study_loads', 'enrollment_revision') && !$hadEnrollmentRevision
    && DB::table('study_loads')->where('enrollment_revision','!=',1)->exists()) {
    fwrite(STDERR, "Enrollment revision backfill verification failed. Review the retained backup.\n");
    exit(1);
}
if (Schema::hasTable('student_adviser_assignments') && !$hadStudentAdvisers
    && DB::table('student_adviser_assignments')->exists()) {
    fwrite(STDERR, "Adviser assignments were unexpectedly inferred during migration. Review the retained backup.\n");
    exit(1);
}
if (Schema::hasTable('request_clarifications') && !$hadClarifications) {
    $guardNames = ['clarification_valid_insert', 'clarification_valid_update', 'clarification_no_delete'];
    if (DB::table('request_clarifications')->exists() || array_diff($guardNames, array_keys($triggers()))) {
        fwrite(STDERR, "Clarification history was inferred or its guards are missing. Review the retained backup.\n");
        exit(1);
    }
}
if (Schema::hasColumn('faculty_assignments', 'verified_at') && !$hadFacultyVerification) {
    foreach (['source_reference', 'verified_by', 'verified_at', 'verified_schedule_revision'] as $column) {
        if (!Schema::hasColumn('faculty_assignments', $column) || DB::table('faculty_assignments')->whereNotNull($column)->exists()) {
            fwrite(STDERR, "Faculty verification was inferred or its fields are missing. Review the retained backup.\n");
            exit(1);
        }
    }
}
if (Schema::hasColumn('consultation_requests', 'initiation_source') && !$hadConsultationOrigin) {
    $guardNames = ['consultation_origin_valid_insert', 'consultation_origin_immutable_update'];
    if (!Schema::hasColumn('consultation_requests', 'initiated_by')
        || DB::table('consultation_requests')->whereNotNull('initiation_source')->orWhereNotNull('initiated_by')->exists()
        || array_diff($guardNames, array_keys($triggers()))) {
        fwrite(STDERR, "Consultation authors were inferred or their guards are missing. Review the retained backup.\n");
        exit(1);
    }
}
if (Schema::hasTable('scheduling_policies') && !$hadSchedulingPolicy) {
    $policies = DB::table('scheduling_policies')->get();
    $expectedPolicy = ['id'=>1, 'availability_preview_days'=>21, 'appointment_suggestion_days'=>28,
        'default_slot_duration_minutes'=>30, 'appointment_reminder_hours'=>24, 'allowed_weekday_mask'=>127, 'revision'=>1];
    $policyValid = $policies->count() === 1 && $policies->first()->updated_by === null;
    foreach ($expectedPolicy as $column => $value) $policyValid = $policyValid && (int) ($policies->first()?->$column ?? -1) === $value;
    $policyDefinition = (string) DB::table('sqlite_master')->where('type','table')->where('name','scheduling_policies')->value('sql');
    if (!$policyValid || !str_contains($policyDefinition, 'scheduling_policy_shape')) {
        fwrite(STDERR, "Scheduling defaults or their constraint differ from the accepted policy. Review the retained backup.\n");
        exit(1);
    }
}
if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $pdo->query('PRAGMA foreign_key_check')->fetchAll()) {
    fwrite(STDERR, "Post-migration database integrity failed. Review the retained backup.\n");
    exit(1);
}
file_put_contents($backup.'.verification.json', json_encode([
    'verified_at'=>now()->toIso8601String(), 'tables'=>count($beforeRows), 'existing_rows_preserved'=>true,
    'private_ocr_files_preserved'=>count($beforeDrafts), 'existing_triggers_preserved'=>count($beforeTriggers),
    'appointment_history_verified'=>Schema::hasColumn('appointments', 'meeting_number'),
    'class_meeting_backfill_verified'=>Schema::hasTable('class_offering_meetings') && !$hadClassMeetings,
    'enrollment_revision_backfill_verified'=>Schema::hasColumn('study_loads','enrollment_revision') && !$hadEnrollmentRevision,
    'empty_adviser_roster_verified'=>Schema::hasTable('student_adviser_assignments') && !$hadStudentAdvisers,
    'empty_clarification_history_and_guards_verified'=>Schema::hasTable('request_clarifications') && !$hadClarifications,
    'nullable_faculty_verification_verified'=>Schema::hasColumn('faculty_assignments', 'verified_at') && !$hadFacultyVerification,
    'unrecorded_consultation_origins_and_guards_verified'=>Schema::hasColumn('consultation_requests', 'initiation_source') && !$hadConsultationOrigin,
    'scheduling_defaults_and_constraint_verified'=>Schema::hasTable('scheduling_policies') && !$hadSchedulingPolicy,
    'integrity'=>'ok', 'foreign_key_errors'=>0,
], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "Development upgrade complete. Existing core record counts unchanged.\n";
echo "Existing appointment instants unchanged.\n";
echo "All prior application records, history triggers and private OCR files preserved; integrity passed.\n";
echo 'Backup: '.$backup.PHP_EOL;
