<?php
declare(strict_types=1);

use App\Http\Controllers\{AdminAccountController, SessionTranscriptionController};
use App\Models\{AppointmentSchedule, ConsultationCase, User};
use App\Services\{CaseLifecycleService, ManagedAccountService, SessionTranscriptionAccess, SessionTranscriptionReader, SmartSchedulingService};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Process, Storage};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/native-bootstrap.php';
try {
    $fixture = transcriptionNativeFixture($argv[1] ?? '');
    $path = str_replace('\\', '/', realpath($argv[2] ?? '') ?: '');
    transcriptionCheck(str_starts_with($path, $fixture['directory'].'/race-') && str_ends_with($path, '.json'), 'Unsafe native job path.');
    $job = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $prefix = substr($path, 0, -5); $directory = dirname($path);
    transcriptionFakeModel($fixture, false);
    $connection = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    transcriptionWrite($prefix.'.ready.json', ['connection_id' => $connection]);
    transcriptionWait(fn () => is_file($prefix.'.go'), 'Native job start timed out.');
    if ($job['action'] === 'lock') {
        $disk = Storage::disk('local'); $disk->makeDirectory('transcription-runtime');
        $lock = fopen($disk->path('transcription-runtime/reader.lock'), 'c');
        transcriptionCheck($lock !== false && flock($lock, LOCK_EX | LOCK_NB), 'Independent lock holder could not acquire lock.');
        try {
            transcriptionWrite($prefix.'.locked.json', ['connection_id' => $connection, 'pid' => getmypid()]);
            transcriptionWait(fn () => is_file($directory.'/release-lock'), 'Native reader lock release timed out.');
        } finally { flock($lock, LOCK_UN); fclose($lock); }
        $result = ['outcome' => 'released', 'connection_id' => $connection];
    } elseif ($job['action'] === 'preview') {
        $actor = User::findOrFail($job['actor_id']); $case = ConsultationCase::findOrFail($job['case_id']);
        $audioPath = $directory.'/fictional-input.wav';
        transcriptionCheck(is_file($audioPath), 'Fictional source missing.');
        $modelStarted = false;
        Process::fake(function () use ($prefix, $directory, $job, $connection, &$modelStarted) {
            $modelStarted = true;
            transcriptionCheck(DB::transactionLevel() === 0, 'Preview retained a transaction during inference.');
            transcriptionWrite($prefix.'.inference.json', ['connection_id' => $connection, 'transaction_level' => DB::transactionLevel(), 'entered_at' => microtime(true)]);
            if ($job['pause_inference'] ?? false) transcriptionWait(fn () => is_file($directory.'/release-preview'), 'Native preview release timed out.');
            return Process::result(json_encode(transcriptionPayload()));
        });
        $request = transcriptionRequest(['appointment_id' => $job['appointment_id'], 'appointment_revision' => $job['revision'], 'recording_permission' => true], $actor,
            ['audio' => new UploadedFile($audioPath, 'fictional.wav', 'audio/wav', UPLOAD_ERR_OK, true)]);
        $response = app(SessionTranscriptionController::class)($request, $case, app(SessionTranscriptionAccess::class), app(SessionTranscriptionReader::class));
        $body = $response->getData(true);
        $result = ['outcome' => $response->getStatusCode() === 200 ? 'preview' : 'rejected', 'status' => $response->getStatusCode(),
            'connection_id' => $connection, 'model_started' => $modelStarted, 'text_present' => array_key_exists('text', $body),
            'cache_control' => $response->headers->get('Cache-Control'), 'finished_at' => microtime(true),
            'runtime_files' => Storage::disk('local')->files('transcription-runtime')];
        if (isset($body['text'])) $result['text_hash'] = hash('sha256', $body['text']);
    } else {
        $actor = User::findOrFail($job['actor_id']);
        try {
            if ($job['action'] === 'toggle') {
                transcriptionToggle($actor, User::findOrFail($job['target_id']));
            } elseif ($job['action'] === 'close') {
                app(CaseLifecycleService::class)->updateCase(ConsultationCase::findOrFail($job['case_id']), $actor, 'closed',
                    'Fictional native closure.', $job['revision'], $job['appointment_id']);
            } elseif ($job['action'] === 'follow-up') {
                app(SmartSchedulingService::class)->proposeFollowUp(ConsultationCase::findOrFail($job['case_id']), $job['candidate_key'], $actor,
                    'Fictional native follow-up.', $job['revision'], $job['appointment_id']);
            } elseif ($job['action'] === 'role-refusal') {
                $target = User::findOrFail($job['target_id']);
                $data = $target->only(['name', 'email', 'institutional_id', 'position_title', 'office_location', 'contact_number']);
                $data += ['account_revision' => app(ManagedAccountService::class)->revision($target), 'role' => User::ROLE_DEAN];
                app(AdminAccountController::class)->update(transcriptionRequest($data, $actor), $target);
            } elseif ($job['action'] === 'attendance-refusal') {
                app(CaseLifecycleService::class)->attendance(AppointmentSchedule::findOrFail($job['appointment_id']), $actor,
                    'no_show', 'Fictional attempted historical rewrite.', $job['revision']);
            } else throw new RuntimeException('Unknown native job action.');
            transcriptionCheck(DB::transactionLevel() === 0, 'Writer did not commit its transaction.');
            $result = ['outcome' => 'committed', 'connection_id' => $connection, 'committed_at' => microtime(true)];
        } catch (ValidationException $error) {
            $result = ['outcome' => 'refused', 'status' => 422, 'fields' => array_keys($error->errors()), 'connection_id' => $connection, 'finished_at' => microtime(true)];
        } catch (HttpException $error) {
            $result = ['outcome' => 'refused', 'status' => $error->getStatusCode(), 'connection_id' => $connection, 'finished_at' => microtime(true)];
        }
    }
    transcriptionWrite($prefix.'.result.json', $result);
    echo json_encode($result).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['outcome' => 'error', 'type' => get_class($error),
        'check' => $error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Native boundary helper failed.',
        'driver_code' => $error instanceof Illuminate\Database\QueryException ? ($error->errorInfo[1] ?? null) : null]).PHP_EOL);
    exit(1);
}
