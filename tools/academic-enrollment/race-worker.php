<?php
declare(strict_types=1);

use App\Models\{StudyLoad,User};
use App\Services\AcademicEnrollmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__).'/repeated-appointments/bootstrap.php';
try {
    $fixture=repeatedAppointmentFixture('mysql',$argv[1] ?? '');$jobPath=realpath($argv[2] ?? '');
    repeatedCheck($jobPath!==false && str_starts_with(str_replace('\\','/',$jobPath),$fixture['directory'].'/academic-enrollment/race-'),'Unsafe enrollment race path.');
    $job=json_decode(file_get_contents($jobPath),true,512,JSON_THROW_ON_ERROR);$prefix=substr($jobPath,0,-5);
    $load=isset($job['enrollment_id']) ? StudyLoad::findOrFail($job['enrollment_id']) : new StudyLoad;
    $actor=User::findOrFail($job['actor_id']);
    repeatedWrite($prefix.'.ready.json',['connection_id'=>(int)DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $deadline=microtime(true)+15;
    while(!is_file(dirname($jobPath).'/go')){repeatedCheck(microtime(true)<$deadline,'Enrollment race start timed out.');usleep(10000);}
    try {
        $review=isset($job['preview']) ? fn(array $context)=>app(App\Services\StudyLoadImportMatcher::class)->recheck($job['preview'],$context) : null;
        $result=app(AcademicEnrollmentService::class)->save($load,$job['input'],$actor,(bool)($job['merge'] ?? false),$review);
        $output=['outcome'=>'saved','revision'=>$result->enrollment_revision,'enrollment_id'=>$result->id];
    } catch(ValidationException $error) {
        $output=['outcome'=>'rejected','status'=>422,'fields'=>array_keys($error->errors())];
    } catch(HttpException $error) { $output=['outcome'=>'rejected','status'=>$error->getStatusCode()]; }
    repeatedWrite($prefix.'.result.json',$output);echo json_encode($output)."\n";
} catch(Throwable $error) {fwrite(STDERR,json_encode(['outcome'=>'error','type'=>get_class($error)])."\n");exit(1);}
