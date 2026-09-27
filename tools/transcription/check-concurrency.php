<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule, ConsultationCase, ConsultationRequest, User};
use App\Services\{SessionTranscriptionAccess, SmartSchedulingService};
use Illuminate\Support\Facades\{Artisan, DB, Storage};
use Symfony\Component\Process\Process;

require __DIR__.'/native-bootstrap.php';
$running = []; $fixture = null; $baseline = null; $lease = null; $passed = false;
try {
    $manifest = realpath($argv[1] ?? '') ?: ''; $fixture = transcriptionNativeFixture($manifest);
    $lease = fopen($fixture['directory'].'/coordinator.lock', 'c');
    transcriptionCheck($lease !== false && flock($lease, LOCK_EX | LOCK_NB), 'Another transcription coordinator is using this fixture.');
    transcriptionAssertBaseline();
    $baseline = ['rows' => transcriptionRows(), 'triggers' => transcriptionTriggers(), 'migration_files' => transcriptionMigrationFiles($fixture)];
    transcriptionWrite($fixture['directory'].'/baseline.json', $baseline);
    transcriptionCheck(Artisan::call('db:seed', ['--class' => Database\Seeders\ConsultaDemoSeeder::class, '--force' => true]) === 0, 'Fictional native seed failed.');
    transcriptionFakeModel($fixture);
    $original = ConsultationRequest::where('request_number', 'CR-DEMO-001')->sole();
    $faculty = $original->faculty; $student = $original->student; $admin = User::where('role', 'admin')->sole();
    $sequence = 0;
    $makeCase = function () use ($original, $faculty, &$sequence): array {
        $sequence++;
        $request = $original->replicate();
        $request->fill(['request_number' => 'CR-NATIVE-TRANSCRIPTION-'.$sequence, 'request_status' => 'completed',
            'reviewed_at' => now(), 'reviewed_by' => $faculty->id])->save();
        $case = ConsultationCase::create(['case_number' => 'CASE-NATIVE-TRANSCRIPTION-'.$sequence,
            'consultation_request_id' => $request->id, 'student_id' => $request->student_id,
            'assigned_role' => User::ROLE_FACULTY, 'assigned_user_id' => $faculty->id, 'case_status' => 'in_progress',
            'opened_at' => now()->subDays(3)]);
        $meeting = AppointmentSchedule::create(['consultation_case_id' => $case->id, 'student_id' => $case->student_id,
            'provider_user_id' => $faculty->id, 'proposed_by' => $faculty->id, 'meeting_number' => 1, 'revision' => 1,
            'scheduled_start' => now()->subDays(2), 'scheduled_end' => now()->subDays(2)->addMinutes(30),
            'student_confirmed_at' => now()->subDays(3), 'completed_at' => now()->subDay(),
            'mode' => 'Face-to-face', 'location_or_link' => 'Fictional native consultation room', 'status' => 'completed']);
        $case->update(['current_appointment_id' => $meeting->id]);
        transcriptionCheck(app(SessionTranscriptionAccess::class)->appointments($case, $faculty)->pluck('id')->all() === [$meeting->id], 'New fictional source is not eligible.');
        return [$request, $case, $meeting];
    };
    $launch = function (string $directory, string $name, array $job) use ($fixture, $manifest, &$running): array {
        $path = $directory.'/'.$name.'.json'; transcriptionWrite($path, $job);
        $process = new Process([PHP_BINARY, __DIR__.'/native-race-worker.php', $manifest, $path], $fixture['app_root']);
        $process->setTimeout(60); $process->start(); $running[] = $process;
        transcriptionWait(function () use ($process, $directory, $name) {
            if (is_file($directory.'/'.$name.'.ready.json')) return true;
            transcriptionCheck($process->isRunning(), 'Worker exited before readiness: '.$process->getErrorOutput()); return false;
        }, 'Worker readiness timed out.');
        touch($directory.'/'.$name.'.go'); return [$process, $path];
    };
    $finish = function (array $worker): array {
        [$process, $path] = $worker;
        transcriptionCheck($process->wait() === 0, 'Native worker failed: '.$process->getErrorOutput());
        return json_decode(file_get_contents(substr($path, 0, -5).'.result.json'), true, 512, JSON_THROW_ON_ERROR);
    };
    $newDirectory = function (string $name) use ($fixture): string {
        $directory = $fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4)); mkdir($directory, 0700, true);
        $pcm = str_repeat("\0\0", 16000);
        file_put_contents($directory.'/fictional-input.wav', 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16).'data'.pack('V', strlen($pcm)).$pcm);
        return $directory;
    };
    $results = [];
    foreach (['faculty-deactivated', 'student-deactivated', 'case-closed', 'head-advanced', 'role-change-refused', 'completed-attendance-refused'] as $name) {
        [$request, $case, $meeting] = $makeCase();
        $directory = $newDirectory($name);
        $preview = $launch($directory, 'preview', ['action' => 'preview', 'actor_id' => $faculty->id, 'case_id' => $case->id,
            'appointment_id' => $meeting->id, 'revision' => $meeting->revision, 'pause_inference' => true]);
        transcriptionWait(function () use ($directory, $preview) {
            if (is_file($directory.'/preview.inference.json')) return true;
            transcriptionCheck($preview[0]->isRunning(), 'Preview exited before inference barrier: '.$preview[0]->getErrorOutput()); return false;
        }, 'Preview inference barrier timed out.');
        $before = transcriptionHashes();
        $common = ['case_id' => $case->id, 'appointment_id' => $meeting->id, 'revision' => $meeting->revision];
        $job = match ($name) {
            'faculty-deactivated' => ['action' => 'toggle', 'actor_id' => $admin->id, 'target_id' => $faculty->id],
            'student-deactivated' => ['action' => 'toggle', 'actor_id' => $admin->id, 'target_id' => $student->id],
            'case-closed' => ['action' => 'close', 'actor_id' => $faculty->id] + $common,
            'head-advanced' => ['action' => 'follow-up', 'actor_id' => $faculty->id,
                'candidate_key' => app(SmartSchedulingService::class)->recommendFollowUpSlots($request->fresh(), 250)->first()?->key] + $common,
            'role-change-refused' => ['action' => 'role-refusal', 'actor_id' => $admin->id, 'target_id' => $faculty->id],
            'completed-attendance-refused' => ['action' => 'attendance-refusal', 'actor_id' => $faculty->id] + $common,
        };
        if ($name === 'head-advanced') transcriptionCheck(is_string($job['candidate_key']), 'No valid follow-up slot in seeded verified context.');
        $writer = $launch($directory, 'writer', $job); $mutation = $finish($writer);
        $afterMutation = transcriptionHashes(); $releaseAt = microtime(true);
        transcriptionCheck($preview[0]->isRunning(), 'Preview ended before writer committed.');
        $denied = str_ends_with($name, '-refused');
        transcriptionCheck($mutation['outcome'] === ($denied ? 'refused' : 'committed'), 'Supported writer/refusal outcome differs.');
        if ($denied) transcriptionCheck($mutation['status'] === 422 && $before === $afterMutation, 'Refused writer changed records.');
        else transcriptionCheck($mutation['committed_at'] < $releaseAt && $before !== $afterMutation, 'Writer did not independently commit during inference.');
        touch($directory.'/release-preview'); $outcome = $finish($preview);
        transcriptionCheck($outcome['connection_id'] !== $mutation['connection_id'], 'Preview/writer must use independent native connections.');
        transcriptionCheck($outcome['status'] === ($denied ? 200 : 409) && $outcome['text_present'] === $denied, 'Wrong post-inference response boundary.');
        transcriptionCheck($afterMutation === transcriptionHashes(), 'Preview changed database rows.');
        transcriptionCheck(Storage::disk('local')->files('transcription-runtime') === ['transcription-runtime/reader.lock'], 'Preview left a temporary upload.');
        $results[$name] = ['mutation' => $mutation, 'preview' => $outcome, 'released_at' => $releaseAt,
            'inference' => json_decode(file_get_contents($directory.'/preview.inference.json'), true),
            'preview_no_database_writes' => true, 'before_hashes' => $before, 'after_mutation_hashes' => $afterMutation];
        transcriptionWrite($directory.'/result.json', $results[$name]);
        if ($name === 'faculty-deactivated') transcriptionToggle($admin, $faculty);
        if ($name === 'student-deactivated') transcriptionToggle($admin, $student);
    }
    [$request, $case, $meeting] = $makeCase(); $directory = $newDirectory('reader-lock');
    $holder = $launch($directory, 'holder', ['action' => 'lock']);
    transcriptionWait(fn () => is_file($directory.'/holder.locked.json'), 'Reader lock was not acquired.');
    $before = transcriptionHashes();
    $job = ['action' => 'preview', 'actor_id' => $faculty->id, 'case_id' => $case->id, 'appointment_id' => $meeting->id, 'revision' => $meeting->revision];
    $blocked = $finish($launch($directory, 'blocked', $job));
    transcriptionCheck($blocked['status'] === 429 && !$blocked['model_started'] && !$blocked['text_present'], 'Shared lock did not stop process before inference.');
    transcriptionCheck($before === transcriptionHashes() && Storage::disk('local')->files('transcription-runtime') === ['transcription-runtime/reader.lock'], 'Busy preview changed data or copied an upload.');
    touch($directory.'/release-lock'); $released = $finish($holder);
    $accepted = $finish($launch($directory, 'accepted', $job));
    transcriptionCheck($accepted['status'] === 200 && $accepted['model_started'] && $accepted['text_present'], 'Released reader did not recover.');
    transcriptionCheck($before === transcriptionHashes() && Storage::disk('local')->files('transcription-runtime') === ['transcription-runtime/reader.lock'], 'Recovered preview changed data or retained audio.');
    $results['independent-reader-lock'] = ['holder' => $released, 'blocked' => $blocked, 'after_release' => $accepted, 'preview_no_database_writes' => true];
    $cleanup = transcriptionCleanup($fixture, $baseline); $baseline = null; $passed = true;
    transcriptionWrite($fixture['directory'].'/concurrency-result.json', ['passed' => true, 'engine' => 'MySQL8.0.46',
        'actual_stale_preview_races' => 4, 'supported_refusals' => 2, 'independent_reader_lock' => true,
        'model_process_mocked_not_accuracy_evidence' => true, 'results' => $results, 'cleanup' => $cleanup]);
    echo json_encode(['passed' => true, 'stale_preview_races' => 4, 'supported_refusals' => 2, 'reader_lock' => true, 'cleanup' => $cleanup]).PHP_EOL;
} catch (Throwable $error) {
    if (class_exists(DB::class)) while (DB::transactionLevel() > 0) DB::rollBack();
    foreach ($running as $process) if ($process->isRunning()) $process->stop(1);
    if ($fixture && $baseline) {
        try { $cleanup = transcriptionCleanup($fixture, $baseline); transcriptionWrite($fixture['directory'].'/failed-run-cleanup.json', $cleanup); }
        catch (Throwable) { fwrite(STDERR, "Native fixture cleanup needs review.\n"); }
    }
    fwrite(STDERR, json_encode(['passed' => false, 'type' => get_class($error),
        'check' => $error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Native transcription acceptance failed.',
        'driver_code' => $error instanceof Illuminate\Database\QueryException ? ($error->errorInfo[1] ?? null) : null]).PHP_EOL);
    exit(1);
} finally {
    if (is_resource($lease)) { flock($lease, LOCK_UN); fclose($lease); }
}
