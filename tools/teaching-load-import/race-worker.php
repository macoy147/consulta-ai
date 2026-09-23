<?php
declare(strict_types=1);

use App\Models\{ClassOffering, ConsultationRequest, User};
use App\Services\{AcademicOfferingService, SmartSchedulingService, TeachingLoadImportMatcher};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/bootstrap.php';
try {
    $fixture = facultyImportFixture('mysql', $argv[1] ?? ''); $jobPath = realpath($argv[2] ?? '');
    facultyImportCheck($jobPath !== false && str_starts_with(str_replace('\\', '/', $jobPath), $fixture['directory'].'/race-'), 'Unsafe Faculty race job path.');
    $job = json_decode(file_get_contents($jobPath), true, 512, JSON_THROW_ON_ERROR); $prefix = substr($jobPath, 0, -5);
    DB::listen(function ($query) use ($prefix): void {
        file_put_contents($prefix.'.queries.jsonl', json_encode(['time' => microtime(true), 'sql' => $query->sql, 'bindings' => $query->bindings, 'milliseconds' => $query->time], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND);
    });
    $actor = User::findOrFail($job['actor_id']);
    $faculty = isset($job['faculty_id']) ? User::findOrFail($job['faculty_id']) : null;
    $offering = isset($job['offering_id']) ? ClassOffering::findOrFail($job['offering_id']) : null;
    $request = isset($job['request_id']) ? ConsultationRequest::findOrFail($job['request_id']) : null;
    facultyImportWrite($prefix.'.ready.json', ['connection_id' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $deadline = microtime(true) + 25;
    while (!is_file(dirname($jobPath).'/go')) { facultyImportCheck(microtime(true) < $deadline, 'Faculty race start timed out.'); usleep(10000); }
    try {
        if ($job['action'] === 'import') {
            $preview = $job['preview'];
            $saved = app(AcademicOfferingService::class)->assignReviewedTeachingLoad($faculty, $preview['reviewed_offerings'],
                ['source_reference' => 'Fictional race source', 'verified' => true, 'restore_offering_ids' => $preview['restore_required_ids']],
                $actor, fn ($context) => app(TeachingLoadImportMatcher::class)->recheck($preview, $context));
            $output = ['outcome' => 'saved', 'ids' => $saved->modelKeys(), 'revisions' => $saved->pluck('schedule_revision')->all()];
        } elseif ($job['action'] === 'assign') {
            $saved = app(AcademicOfferingService::class)->assignInstructor($offering, $faculty->id, $job['revision'], $actor);
            $output = ['outcome' => 'saved', 'id' => $saved->id, 'revision' => $saved->schedule_revision];
        } elseif ($job['action'] === 'booking') {
            $saved = app(SmartSchedulingService::class)->propose($request, $job['candidate_key'], $actor, 'Fictional native race booking.', 0, 0);
            $output = ['outcome' => 'saved', 'id' => $saved->id];
        } else throw new RuntimeException('Unknown Faculty race action.');
    } catch (ValidationException $error) { $output = ['outcome' => 'rejected', 'status' => 422, 'fields' => array_keys($error->errors())]; }
    catch (HttpException $error) { $output = ['outcome' => 'rejected', 'status' => $error->getStatusCode()]; }
    facultyImportWrite($prefix.'.result.json', $output); echo json_encode($output).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['outcome' => 'error', 'type' => get_class($error), 'driver_code' => $error instanceof Illuminate\Database\QueryException ? ($error->errorInfo[1] ?? null) : null]).PHP_EOL); exit(1);
}
