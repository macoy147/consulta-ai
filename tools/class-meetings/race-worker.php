<?php
declare(strict_types=1);

use App\Models\{ClassOffering, User};
use App\Services\AcademicOfferingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__).'/repeated-appointments/bootstrap.php';
try {
    $fixture=repeatedAppointmentFixture('mysql',$argv[1] ?? '');
    $jobPath=realpath($argv[2] ?? '');
    repeatedCheck($jobPath!==false && str_starts_with(str_replace('\\','/',$jobPath),$fixture['directory'].'/class-meetings/race-'),'Unsafe class race path.');
    $job=json_decode(file_get_contents($jobPath),true,512,JSON_THROW_ON_ERROR); $prefix=substr($jobPath,0,-5);
    $offering=isset($job['offering_id']) ? ClassOffering::findOrFail($job['offering_id']) : null;
    $actor=User::findOrFail($job['actor_id']);
    repeatedWrite($prefix.'.ready.json',['connection_id'=>(int)DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $deadline=microtime(true)+15;
    while(!is_file(dirname($jobPath).'/go')) { repeatedCheck(microtime(true)<$deadline,'Class race start timed out.'); usleep(10000); }
    repeatedWrite($prefix.'.attempt.json',['started'=>true]);
    try {
        $service=app(AcademicOfferingService::class);
        if($job['action']==='availability') {
            $request=Illuminate\Http\Request::create('/faculty/availability','POST',$job['input']);
            $request->setUserResolver(fn()=>$actor); app()->instance('request',$request);
            Illuminate\Support\Facades\Auth::setUser($actor);
            app(App\Http\Controllers\ProposalDemoController::class)->storeAvailability($request);
            $output=['outcome'=>'saved'];
        } else {
            $result=match($job['action']) {
                'save'=>$service->save($offering,$job['input'],$actor),
                'assign'=>$service->assignInstructor($offering,$job['faculty_id'],$job['revision'],$actor),
                default=>throw new RuntimeException('Unknown fixture action.'),
            };
            $output=['outcome'=>'saved','revision'=>$result->schedule_revision];
        }
    } catch(ValidationException $error) {
        $output=['outcome'=>'rejected','status'=>422,'fields'=>array_keys($error->errors())];
    } catch(HttpException $error) {
        $output=['outcome'=>'rejected','status'=>$error->getStatusCode()];
    }
    repeatedWrite($prefix.'.result.json',$output); echo json_encode($output)."\n";
} catch(Throwable $error) { fwrite(STDERR,json_encode(['outcome'=>'error','type'=>get_class($error)])."\n"); exit(1); }
