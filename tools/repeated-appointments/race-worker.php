<?php
declare(strict_types=1);

use App\Models\{ConsultationCase, User};
use App\Services\SmartSchedulingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/bootstrap.php';
try {
    $fixture = repeatedAppointmentFixture('mysql', $argv[1] ?? '');
    $jobPath = realpath($argv[2] ?? '');
    repeatedCheck($jobPath !== false && str_starts_with(str_replace('\\','/',$jobPath), $fixture['directory'].'/race-'), 'Unsafe race job path.');
    $job = json_decode(file_get_contents($jobPath), true, 512, JSON_THROW_ON_ERROR);
    $prefix = substr($jobPath, 0, -5);
    Carbon::setTestNow(Carbon::parse('2026-09-21 08:00:00', 'UTC'));
    $case = ConsultationCase::findOrFail($job['case_id']);
    $actor = User::findOrFail($job['actor_id']);
    $connectionId = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    repeatedWrite($prefix.'.ready.json', ['connection_id'=>$connectionId]);
    $deadline = microtime(true) + 15;
    while (!is_file(dirname($jobPath).'/go')) { repeatedCheck(microtime(true)<$deadline, 'Race start timed out.'); usleep(10000); }
    repeatedWrite($prefix.'.attempt.json', ['connection_id'=>$connectionId]);
    try {
        $meeting = app(SmartSchedulingService::class)->proposeFollowUp($case, $job['candidate_key'], $actor,
            'Fictional concurrent follow-up review.', $job['expected_revision'], $job['expected_head_id']);
        $result = ['outcome'=>'created', 'appointment_id'=>$meeting->id];
    } catch (ValidationException $error) {
        $result = ['outcome'=>'rejected', 'status'=>422, 'fields'=>array_keys($error->errors())];
    } catch (HttpException $error) {
        $result = ['outcome'=>'rejected', 'status'=>$error->getStatusCode()];
    }
    repeatedWrite($prefix.'.result.json', $result);
    echo json_encode($result)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['outcome'=>'error', 'type'=>get_class($error)])."\n");
    exit(1);
}
