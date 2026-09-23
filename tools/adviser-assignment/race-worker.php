<?php
declare(strict_types=1);

use App\Models\{AcademicTerm,User};
use App\Services\{ConsultationRequestService,StudentAdviserAssignmentService};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/bootstrap.php';
try {
    $fixture=adviserFixture('mysql',$argv[1] ?? '');$jobPath=realpath($argv[2] ?? '');
    adviserCheck($jobPath!==false && str_starts_with(str_replace('\\','/',$jobPath),$fixture['directory'].'/race-'),'Unsafe adviser race path.');
    $job=json_decode(file_get_contents($jobPath),true,512,JSON_THROW_ON_ERROR);$prefix=substr($jobPath,0,-5);
    DB::listen(function($query) use($prefix): void {
        file_put_contents($prefix.'.queries.jsonl',json_encode(['time'=>microtime(true),'sql'=>$query->sql,'bindings'=>$query->bindings,'milliseconds'=>$query->time],JSON_THROW_ON_ERROR).PHP_EOL,FILE_APPEND);
    });
    $student=User::findOrFail($job['student_id']);
    $actor=isset($job['actor_id'])?User::findOrFail($job['actor_id']):null;
    $term=isset($job['term_id'])?AcademicTerm::findOrFail($job['term_id']):null;
    if($job['action']==='request') {
        $assessment=app(App\Services\AutomatedTriageService::class)->assessAutomatically($job['input']['concern_title'],$job['input']['concern_description'],!empty($job['input']['study_load_item_id']));
        adviserCheck($assessment['request_type']===(!empty($job['input']['study_load_item_id'])?'subject':'general'),'Race input must exercise its intended routing branch.');
    }
    adviserWrite($prefix.'.ready.json',['connection_id'=>(int)DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $deadline=microtime(true)+20;
    while(!is_file(dirname($jobPath).'/go')) { adviserCheck(microtime(true)<$deadline,'Adviser race start timed out.');usleep(10000); }
    try {
        if($job['action']==='assignment') {
            $saved=app(StudentAdviserAssignmentService::class)->save($student,$term,$job['input'],$actor);
            $output=['outcome'=>'saved','assignment_id'=>$saved->id,'revision'=>$saved->revision];
        } elseif($job['action']==='request') {
            $saved=app(ConsultationRequestService::class)->submit($student,$job['input']);
            $output=['outcome'=>'saved','request_id'=>$saved->id,'reference'=>$saved->request_number,'faculty_id'=>$saved->assigned_faculty_id];
        } else throw new RuntimeException('Unknown race action.');
    }catch(ValidationException $error){$output=['outcome'=>'rejected','status'=>422,'fields'=>array_keys($error->errors())];}
    catch(HttpException $error){$output=['outcome'=>'rejected','status'=>$error->getStatusCode()];}
    adviserWrite($prefix.'.result.json',$output);echo json_encode($output).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,json_encode(['outcome'=>'error','type'=>get_class($error)]).PHP_EOL);exit(1);}
