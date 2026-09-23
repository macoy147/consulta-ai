<?php
declare(strict_types=1);

use App\Models\{AcademicTerm, AppointmentSchedule, AuditLog, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAssignment, FacultyAvailability, StudyLoad, Subject, User};
use App\Services\{AcademicEnrollmentService, AcademicOfferingService, IntakeEligibilityService, SmartSchedulingService, TeachingLoadImportMatcher};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan, DB, Schema};
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';
$processes = [];
try {
    $manifest = $argv[1] ?? ''; $fixture = facultyImportFixture('mysql', $manifest);
    facultyImportCheck(DB::table('users')->count() === 0, 'Use the empty leased disposable fixture.');
    facultyImportCheck(Artisan::call('migrate', ['--force' => true]) === 0, 'Baseline migration failed.');
    facultyImportCheck(Schema::hasColumn('faculty_assignments', 'verified_at'), 'Active Faculty verification migration is required.');
    facultyImportCheck(Artisan::call('db:seed', ['--class' => Database\Seeders\ConsultaDemoSeeder::class, '--force' => true]) === 0, 'Fictional seed failed.');
    // New target precedes all race participants, so a held first user never leaves a
    // worker holding another user's row needed by the controlled writer.
    $makeUser = fn ($role, $id) => User::create(['name' => 'Fictional '.$id, 'email' => strtolower($id).'@example.test', 'institutional_id' => $id,
        'password' => 'password123', 'role' => $role, 'account_status' => 'active']);
    $faculty = $makeUser('faculty', '000FAC-RACE'); $otherFaculty = $makeUser('faculty', '000FAC-OTHER');
    $admin = $makeUser('admin', 'FIC-RACE-ADMIN1'); $otherAdmin = $makeUser('admin', 'FIC-RACE-ADMIN2');
    $student = $makeUser('student', '00928394');
    $term = AcademicTerm::where('is_active', true)->sole();
    $subject = Subject::create(['subject_code' => 'FIC-RACE-101', 'subject_title' => 'Fictional race class', 'units' => 3, 'is_active' => true]);
    $service = app(AcademicOfferingService::class); $matcher = app(TeachingLoadImportMatcher::class);
    $block = fn ($day, $start = '09:00:00', $end = '10:00:00', $room = 'Fictional room') => ['day_of_week' => $day, 'start_time' => $start,
        'end_time' => $end, 'room_or_link' => $room, 'delivery_mode' => 'Face-to-face'];
    $newClass = function ($edp, $blocks) use ($term, $subject): ClassOffering {
        $row = ClassOffering::create(['academic_term_id' => $term->id, 'subject_id' => $subject->id, 'edp_code' => $edp,
            'section_code' => '4R', 'status' => 'active', 'schedule_revision' => 1] + $blocks[0]);
        foreach ($blocks as $index => $item) $row->meetings()->create($item + ['position' => $index + 1]);
        return $row;
    };
    $preview = function (array $classes) use ($faculty, $term, $subject, $matcher): array {
        $rows = [];
        foreach ($classes as $class) foreach ($class->meetings()->get() as $meeting) $rows[] = ['edp_code' => $class->edp_code,
            'subject_code' => $subject->subject_code, 'section' => '4R', 'units' => '3', 'type' => 'LEC', 'days' => $meeting->day_of_week,
            'time' => $meeting->start_time.'-'.$meeting->end_time, 'room' => $meeting->room_or_link];
        $result = $matcher->preview($faculty, ['fields' => ['faculty_name' => $faculty->name, 'faculty_id' => $faculty->institutional_id,
            'semester' => $term->semester, 'school_year' => $term->academic_year], 'subjects' => $rows, 'is_sample' => false, 'truncated' => false]);
        facultyImportCheck($result['ready'] === true, 'Race source must match before concurrency begins.'); return $result;
    };
    $job = fn ($matched, $actor = null) => ['action' => 'import', 'faculty_id' => $faculty->id, 'actor_id' => ($actor ?? $admin)->id, 'preview' => $matched];
    $snapshot = function (): array {
        $out = [];
        foreach (['class_offerings', 'class_offering_meetings', 'faculty_assignments', 'study_loads', 'study_load_items', 'availability_slots',
            'consultation_requests', 'consultation_cases', 'appointments', 'case_events', 'system_notifications', 'audit_logs'] as $table) {
            $out[$table] = hash('sha256', DB::table($table)->orderBy('id')->get()->toJson());
        }
        return $out;
    };
    $retire = fn ($classes) => ClassOffering::whereKey(array_map(fn ($row) => $row->id, $classes))->update(['status' => 'inactive']);
    $race = function (string $name, array $jobs, string $lockTable, int $lockId, ?callable $beforeUnlock = null,
        array $expected = ['rejected', 'saved']) use ($fixture, $manifest, &$processes): array {
        facultyImportCheck(in_array($lockTable, ['users', 'academic_terms'], true), 'Unsafe fixture lock table.');
        $directory = $fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4)); mkdir($directory, 0700, true); $processes = [];
        foreach ($jobs as $index => $payload) {
            $path = $directory.'/worker-'.$index.'.json'; facultyImportWrite($path, $payload);
            $process = new Process([PHP_BINARY, __DIR__.'/race-worker.php', $manifest, $path], $fixture['app_root']);
            $process->setTimeout(60); $process->start(); $processes[] = $process;
        }
        $wait = function (callable $ready, string $message) use (&$processes): void {
            $deadline = microtime(true) + 25;
            while (!$ready()) {
                foreach ($processes as $process) facultyImportCheck($process->isRunning(), 'Faculty worker exited early: '.$process->getErrorOutput());
                facultyImportCheck(microtime(true) < $deadline, $message); usleep(10000);
            }
        };
        $wait(fn () => is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'), 'Faculty workers did not start.');
        $ids = []; foreach ([0, 1] as $index) $ids[] = json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'), true)['connection_id'];
        facultyImportCheck($ids[0] !== $ids[1], 'Independent native connections are required.');
        DB::beginTransaction(); DB::table($lockTable)->where('id', $lockId)->lockForUpdate()->first(); touch($directory.'/go');
        $wait(function () use ($ids, $lockTable): bool {
            $queries = DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)', $ids);
            return count(array_filter($queries, fn ($row) => str_contains(strtolower((string) $row->INFO), 'for update') && str_contains(strtolower((string) $row->INFO), $lockTable))) === 2;
        }, 'Both native writers were not observed at the controlled lock.');
        facultyImportWrite($directory.'/barrier.json', ['lock_table' => $lockTable, 'lock_id' => $lockId,
            'processes' => DB::select('SELECT ID,INFO,STATE FROM information_schema.PROCESSLIST WHERE ID IN (?,?)', $ids)]);
        if ($beforeUnlock) $beforeUnlock(); DB::commit(); $outcomes = [];
        foreach ($processes as $index => $process) {
            facultyImportCheck($process->wait() === 0, 'Faculty race worker failed: '.$process->getErrorOutput());
            $outcomes[] = json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'), true, 512, JSON_THROW_ON_ERROR);
        }
        $processes = []; $sorted = array_column($outcomes, 'outcome'); sort($sorted);
        $result = ['independent_connections' => 2, 'both_writers_observed_at_lock' => true, 'outcomes' => $outcomes]; facultyImportWrite($directory.'/result.json', $result);
        facultyImportCheck($sorted === $expected, 'Unexpected Faculty race outcomes for '.$name.': '.json_encode($sorted));
        echo json_encode(['race' => $name, 'passed' => true]).PHP_EOL;
        return $result;
    };
    $results = [];
    $a = $newClass('RACE-001', [$block('Monday')]); $b = $newClass('RACE-002', [$block('Tuesday')]);
    $matched = $preview([$a, $b]); $auditBefore = AuditLog::count();
    $results['same_revision_batch'] = $race('same-revision-batch', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id);
    facultyImportCheck(ClassOffering::whereKey([$a->id, $b->id])->where('schedule_revision', 2)->count() === 2
        && FacultyAssignment::whereIn('class_offering_id', [$a->id, $b->id])->count() === 2 && AuditLog::count() === $auditBefore + 2, 'Same revision batch was not saved exactly once.');
    $retire([$a, $b]);

    $a = $newClass('RACE-003', [$block('Monday')]); $b = $newClass('RACE-004', [$block('Tuesday')]); $matched = $preview([$a, $b]); $auditBefore = AuditLog::count();
    $results['manual_instructor_versus_batch'] = $race('manual-versus-batch', [$job($matched), ['action' => 'assign', 'faculty_id' => $otherFaculty->id,
        'actor_id' => $otherAdmin->id, 'offering_id' => $a->id, 'revision' => 1]], 'academic_terms', $term->id);
    $importWon = $results['manual_instructor_versus_batch']['outcomes'][0]['outcome'] === 'saved';
    facultyImportCheck(FacultyAssignment::whereIn('class_offering_id', [$a->id, $b->id])->count() === ($importWon ? 2 : 1)
        && $b->fresh()->schedule_revision === ($importWon ? 2 : 1) && AuditLog::count() === $auditBefore + ($importWon ? 2 : 1), 'Manual-versus-batch left a partial import.');
    $retire([$a, $b]);

    $a = $newClass('RACE-005', [$block('Monday')]); $b = $newClass('RACE-006', [$block('Tuesday')]); $matched = $preview([$a, $b]); $after = null;
    $results['schedule_changed_before_import'] = $race('changed-schedule', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id,
        function () use ($service, $a, $admin, $block, $snapshot, &$after): void {
            $service->save($a, $a->only(['academic_term_id', 'subject_id', 'edp_code', 'section_code', 'status', 'schedule_revision']) + ['meetings' => [$block('Wednesday')]], $admin);
            $after = $snapshot();
        }, ['rejected', 'rejected']);
    facultyImportCheck($after === $snapshot(), 'Rejected imports changed data after the schedule edit.'); $retire([$a, $b]);

    $a = $newClass('RACE-007', [$block('Monday')]); $matched = $preview([$a]); $before = $snapshot();
    $results['faculty_deactivated_before_import'] = $race('faculty-deactivated', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id,
        function () use ($faculty): void {
            $current = User::whereKey($faculty->id)->lockForUpdate()->firstOrFail();
            app(IntakeEligibilityService::class)->mutate($current, ['account_status' => 'inactive'], function () use ($current) { $current->update(['account_status' => 'inactive']); return $current; });
        }, ['rejected', 'rejected']);
    facultyImportCheck($before === $snapshot(), 'Deactivated Faculty left import side effects.');
    DB::transaction(function () use ($faculty): void { $current = User::whereKey($faculty->id)->lockForUpdate()->firstOrFail();
        app(IntakeEligibilityService::class)->mutate($current, ['account_status' => 'active'], function () use ($current) { $current->update(['account_status' => 'active']); return $current; }); });
    $retire([$a]);

    $a = $newClass('RACE-008', [$block('Monday')]); $matched = $preview([$a]); $before = $snapshot(); $oldEnd = $term->end_date->toDateString();
    $results['term_changed_before_import'] = $race('term-changed', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id,
        function () use ($term): void { $current = AcademicTerm::whereKey($term->id)->lockForUpdate()->firstOrFail(); $current->update(['end_date' => SchoolTime::today()->subDay()->toDateString()]); }, ['rejected', 'rejected']);
    facultyImportCheck($before === $snapshot(), 'Changed term left import side effects.'); $term->fresh()->update(['end_date' => $oldEnd]); $retire([$a]);

    $a = $newClass('RACE-009', [$block('Monday')]);
    FacultyAssignment::create(['class_offering_id' => $a->id, 'faculty_user_id' => $faculty->id, 'assignment_type' => 'instructor', 'is_active' => true]);
    $matched = $preview([$a]); $after = null;
    $results['new_enrolled_participant_before_import'] = $race('new-enrolled-participant', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id,
        function () use ($a, $term, $student, $admin, $snapshot, &$after): void {
            app(AcademicEnrollmentService::class)->save(new StudyLoad, ['student_user_id' => $student->id, 'academic_term_id' => $term->id,
                'enrollment_revision' => 0, 'program_code' => 'BSIT', 'program_name' => 'Fictional program', 'year_level' => '4', 'section_code' => '4R',
                'source_reference' => 'Fictional enrollment race source', 'verified' => true, 'class_offering_ids' => [$a->id]], $admin);
            $after = $snapshot();
        }, ['rejected', 'rejected']);
    facultyImportCheck($after === $snapshot(), 'Changed participant set was not rejected atomically.'); $retire([$a]);

    $a = $newClass('RACE-010', [$block('Monday')]); $matched = $preview([$a]); $before = $snapshot(); $oldUnits = $subject->units;
    $results['catalog_changed_without_offering_revision'] = $race('catalog-units-changed', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id,
        function () use ($subject): void { $current = Subject::whereKey($subject->id)->lockForUpdate()->firstOrFail(); $current->update(['units' => 4]); }, ['rejected', 'rejected']);
    facultyImportCheck($before === $snapshot(), 'Changed catalog fingerprint left import side effects.'); $subject->fresh()->update(['units' => $oldUnits]); $retire([$a]);

    $newRequest = function (string $suffix) use ($student, $faculty, $term): ConsultationRequest {
        $request = ConsultationRequest::create(['request_number' => 'FAC-RACE-'.$suffix, 'student_id' => $student->id, 'academic_term_id' => $term->id,
            'assigned_faculty_id' => $faculty->id, 'request_type' => 'general', 'concern_title' => 'Fictional schedule request',
            'concern_description' => 'Fictional native booking acceptance.', 'preferred_mode' => 'Either', 'request_status' => 'faculty_review',
            'submitted_at' => now(), 'reviewed_at' => now(), 'reviewed_by' => $faculty->id]);
        ConsultationCase::create(['case_number' => 'FAC-CASE-'.$suffix, 'consultation_request_id' => $request->id, 'student_id' => $student->id,
            'assigned_user_id' => $faculty->id, 'assigned_role' => 'faculty', 'case_status' => 'open', 'priority' => 'Normal', 'opened_at' => now()]);
        return $request;
    };
    $date = SchoolTime::today()->addDays(2);
    FacultyAvailability::create(['staff_user_id' => $faculty->id, 'availability_type' => 'specific_date', 'available_date' => $date->toDateString(),
        'day_of_week' => $date->format('l'), 'start_time' => '14:00:00', 'end_time' => '15:00:00', 'slot_duration_minutes' => 30,
        'mode' => 'Face-to-face', 'location_or_link' => 'Fictional race booking room', 'is_active' => true]);
    $scheduler = app(SmartSchedulingService::class); $request = $newRequest('BEFORE'); $candidate = $scheduler->recommendSlots($request, 250)->firstOrFail();
    $a = $newClass('RACE-011', [$block($candidate->start->format('l'), $candidate->start->format('H:i:s'), $candidate->end->format('H:i:s'))]);
    $matched = $preview([$a]); $after = null;
    $results['booking_committed_before_import'] = $race('booking-before-import', [$job($matched), $job($matched, $otherAdmin)], 'users', $faculty->id,
        function () use ($scheduler, $request, $candidate, $faculty, $snapshot, &$after): void {
            $scheduler->propose($request, $candidate->key, $faculty, 'Fictional booking committed before import.', 0, 0); $after = $snapshot();
        }, ['rejected', 'rejected']);
    facultyImportCheck($after === $snapshot(), 'Import altered the committed consultation or partially assigned the class.'); $retire([$a]);

    $request = $newRequest('VERSUS'); $candidate = $scheduler->recommendSlots($request, 250)->firstOrFail();
    $a = $newClass('RACE-012', [$block($candidate->start->format('l'), $candidate->start->format('H:i:s'), $candidate->end->format('H:i:s'))]);
    $matched = $preview([$a]); $auditBefore = AuditLog::count(); $bookingBefore = AppointmentSchedule::count();
    $availabilityBefore = DB::table('availability_slots')->orderBy('id')->get()->toJson();
    $results['booking_versus_import'] = $race('booking-versus-import', [$job($matched), ['action' => 'booking', 'request_id' => $request->id,
        'actor_id' => $faculty->id, 'candidate_key' => $candidate->key]], 'users', $faculty->id);
    $importWon = $results['booking_versus_import']['outcomes'][0]['outcome'] === 'saved';
    facultyImportCheck($a->fresh()->schedule_revision === ($importWon ? 2 : 1) && AppointmentSchedule::count() === $bookingBefore + ($importWon ? 0 : 1)
        && FacultyAssignment::where('class_offering_id', $a->id)->count() === ($importWon ? 1 : 0)
        && AuditLog::count() === $auditBefore + 1 && $availabilityBefore === DB::table('availability_slots')->orderBy('id')->get()->toJson(), 'Booking and import did not serialize safely.');

    // A native failure on the second audit must undo the already-written first
    // assignment, both catalog revisions, and every audit in this batch.
    $retire([$a]);
    $first = $newClass('RACE-013', [$block('Sunday', '06:00:00', '06:30:00')]);
    $second = $newClass('RACE-014', [$block('Sunday', '06:30:00', '07:00:00')]);
    $matched = $preview([$first, $second]); $before = $snapshot(); $failed = false;
    DB::unprepared("CREATE TRIGGER faculty_import_fixture_fail_audit BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action = 'academic.instructor_assigned' AND NEW.subject_type = 'class_offering' AND NEW.subject_id = ".(int) $second->id." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Faculty fixture second audit failure'; END IF; END");
    try {
        try {
            $service->assignReviewedTeachingLoad($faculty, $matched['reviewed_offerings'], ['source_reference'=>'Fictional native rollback source',
                'verified'=>true, 'restore_offering_ids'=>$matched['restore_required_ids']], $admin, fn ($context) => $matcher->recheck($matched, $context));
        } catch (Illuminate\Database\QueryException $error) {
            facultyImportCheck((int) ($error->errorInfo[1] ?? 0) === 1644, 'Unexpected native audit failure cause.'); $failed = true;
        }
        facultyImportCheck($failed && $before === $snapshot(), 'Native second audit failure did not roll back the complete batch.');
    } finally { DB::unprepared('DROP TRIGGER faculty_import_fixture_fail_audit'); }
    echo json_encode(['native_second_audit_failure_rollback'=>true]).PHP_EOL;

    $result = ['passed' => true, 'engine' => DB::selectOne('SELECT VERSION() AS version')->version, 'races' => $results,
        'native_second_audit_failure_rollback'=>true,
        'all_or_nothing_batch' => true, 'no_partial_rejected_writes' => true, 'booking_history_and_availability_preserved' => true, 'fictional_only' => true];
    facultyImportWrite($fixture['directory'].'/concurrency-result.json', $result);
    echo json_encode(['passed' => true, 'engine' => $result['engine'], 'races' => count($results)]).PHP_EOL;
    facultyImportCheck(Artisan::call('migrate:fresh', ['--force' => true]) === 0, 'Disposable cleanup failed.');
    facultyImportCheck(DB::table('users')->count() === 0 && Schema::hasColumn('faculty_assignments', 'verified_at'), 'Unexpected cleanup state.');
} catch (Throwable $error) {
    if (class_exists(DB::class)) while (DB::transactionLevel() > 0) DB::rollBack();
    foreach ($processes as $process) if ($process->isRunning()) $process->stop(1);
    fwrite(STDERR, json_encode(['passed' => false, 'error_type' => get_class($error),
        'check' => $error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Faculty concurrency fixture check failed.',
        'driver_code' => $error instanceof Illuminate\Database\QueryException ? ($error->errorInfo[1] ?? null) : null]).PHP_EOL); exit(1);
}
