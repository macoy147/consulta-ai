<?php
declare(strict_types=1);
use App\Models\{AuditLog,ConsultationRequest,FacultyAssignment,IntakeRoute,StudentAdviserAssignment,User};
use App\Services\{FacultyConsultationRequestService,IntakeEligibilityService};
use Illuminate\Support\Facades\{Artisan,DB,Schema};
use Symfony\Component\Process\Process;
require __DIR__.'/bootstrap.php';
$processes=[];
try {
    $manifest=realpath($argv[1]??'')?:'';$fixture=facultyIntakeFixture('mysql',$manifest);
    facultyIntakeCheck(DB::table('users')->count()===0,'Use the empty active-baseline leased fixture.');
    facultyIntakeCheck(Artisan::call('migrate',['--force'=>true])===0,'Baseline migration failed.');
    facultyIntakeCheck(Schema::hasColumn('consultation_requests','initiation_source'),'Active090 origin migration is required.');
    facultyIntakeCheck(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0,'Fictional seed failed.');
    $original=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();$student=$original->student;$faculty=$original->faculty;
    $service=app(FacultyConsultationRequestService::class);$lockUserId=min($student->id,$faculty->id);
    $input=function(string $context='class')use($service,$original,$faculty,$student):array{
        $item=$context==='class'?$original->study_load_item_id:null;$selection=$service->selection($faculty,$student->id,$context,$item);
        return ['student_id'=>$student->id,'context'=>$context,'study_load_item_id'=>$item,'context_version'=>$selection['context_version'],
            'concern_title'=>'Fictional learning progress','concern_description'=>'We should discuss the fictional academic learning objectives.', 'student_visibility_acknowledgment'=>1];
    };
    $jobs=function(string $context='class')use($input,$faculty):array{
        $payload=$input($context);return [['action'=>'faculty','actor_id'=>$faculty->id,'input'=>$payload],['action'=>'faculty','actor_id'=>$faculty->id,'input'=>$payload]];
    };
    $snapshot=function():array{
        $result=[];foreach(['consultation_requests','consultation_cases','routing_decisions','ai_assessments','case_events','audit_logs','system_notifications'] as $table)
            $result[$table]=hash('sha256',DB::table($table)->orderBy('id')->get()->toJson());return $result;
    };
    $changeAccount=function(User $user,array $changes):void{
        DB::transaction(function()use($user,$changes){$current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(IntakeEligibilityService::class)->mutate($current,$changes,function()use($current,$changes){$current->update($changes);return $current;});});
    };
    $race=function(string $name,array $jobs,?callable $beforeUnlock=null,array $expected=['rejected','saved']) use($fixture,$manifest,$lockUserId,&$processes): array {
        $directory=$fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4));mkdir($directory,0700,true);$processes=[];
        foreach($jobs as $index=>$job) {
            $path=$directory.'/worker-'.$index.'.json';facultyIntakeWrite($path,$job);
            $process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$path],$fixture['app_root']);$process->setTimeout(40);$process->start();$processes[]=$process;
        }
        $wait=function(callable $ready,string $message) use(&$processes): void {
            $deadline=microtime(true)+18;while(!$ready()) {
                foreach($processes as $process)facultyIntakeCheck($process->isRunning(),'Faculty intake worker exited early: '.$process->getErrorOutput());
                facultyIntakeCheck(microtime(true)<$deadline,$message);usleep(10000);
            }
        };
        $wait(fn()=>is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'),'Faculty intake workers did not start.');
        $connections=[];foreach([0,1] as $index)$connections[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'),true)['connection_id'];
        facultyIntakeCheck($connections[0]!==$connections[1],'Independent native connections are required.');
        DB::beginTransaction();DB::table('users')->where('id',$lockUserId)->lockForUpdate()->first();touch($directory.'/go');
        $wait(function() use($connections): bool {
            $queries=DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections);
            return count(array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),'for update') && str_contains(strtolower((string)$row->INFO),'users')))===2;
        },'Both writers were not observed at actual participant locks.');
        facultyIntakeWrite($directory.'/barrier.json',['holding_user_id'=>$lockUserId,
            'processes'=>DB::select('SELECT ID,INFO,STATE FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections)]);
        if($beforeUnlock)$beforeUnlock();DB::commit();$results=[];
        foreach($processes as $index=>$process) {
            facultyIntakeCheck($process->wait()===0,'Faculty intake worker failed: '.$process->getErrorOutput());
            $results[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);
        }
        $processes=[];$outcomes=array_column($results,'outcome');sort($outcomes);
        $result=['independent_connections'=>2,'both_writers_observed_at_participant_lock'=>true,'outcomes'=>$results];facultyIntakeWrite($directory.'/result.json',$result);
        facultyIntakeCheck($outcomes===$expected,'Unexpected outcomes for '.$name.': '.json_encode($outcomes));return $result;
    };

    $results=[];$before=ConsultationRequest::count();$concurrent=$jobs();
    $concurrent[1]=['action'=>'student','actor_id'=>$student->id,'input'=>['study_load_item_id'=>$original->study_load_item_id,
        'concern_title'=>'Fictional academic consultation','concern_description'=>'I need help understanding the fictional course learning objectives.',
        'preferred_mode'=>'Either','privacy_acknowledgment'=>1]];
    $results['student_and_faculty_distinct_origin_references']=$race('student-faculty',$concurrent,null,['saved','saved']);
    $created=ConsultationRequest::whereNotNull('initiation_source')->get();
    facultyIntakeCheck(ConsultationRequest::count()===$before+2 && $created->count()===2 && $created->pluck('request_number')->unique()->count()===2
        && $created->pluck('initiation_source')->sort()->values()->all()===['faculty','student'],'Concurrent authors collided or lost their actual origin.');

    $load=$original->studyLoadItem->studyLoad;$before=$snapshot();
    $results['enrollment_revision_changed_before_lock']=$race('enrollment-changed',$jobs(),fn()=>$load->increment('enrollment_revision'),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Changed enrollment left partial request effects.');

    $assignment=FacultyAssignment::where('class_offering_id',$original->studyLoadItem->class_offering_id)->where('is_active',true)->sole();$other=User::where('email','faculty2@consulta.ai')->sole();
    $before=$snapshot();$results['instructor_replaced_before_lock']=$race('instructor-replaced',$jobs(),fn()=>$assignment->update(['faculty_user_id'=>$other->id]),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Replaced instructor left partial request effects.');$assignment->update(['faculty_user_id'=>$faculty->id]);

    $before=$snapshot();$results['student_deactivated_before_lock']=$race('student-deactivated',$jobs(),fn()=>$changeAccount($student,['account_status'=>'inactive']),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Unavailable student left partial request effects.');$changeAccount($student,['account_status'=>'active']);

    $before=$snapshot();$results['faculty_role_changed_before_lock']=$race('faculty-role-changed',$jobs(),fn()=>$changeAccount($faculty,['role'=>'student']),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Changed author role left partial request effects.');$changeAccount($faculty,['role'=>'faculty']);

    $roster=StudentAdviserAssignment::create(['student_user_id'=>$student->id,'academic_term_id'=>$original->academic_term_id,'mode'=>'assigned','faculty_user_id'=>$faculty->id,'revision'=>1]);
    $before=$snapshot();$results['adviser_replaced_before_lock']=$race('adviser-replaced',$jobs('advising'),fn()=>$roster->update(['faculty_user_id'=>$other->id,'revision'=>2]),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Replaced adviser left partial request effects.');$roster->update(['faculty_user_id'=>$faculty->id,'revision'=>3]);

    $route=IntakeRoute::where('route_code','faculty_adviser')->sole();$mode=$route->mode;
    $before=$snapshot();$results['global_channel_disabled_before_lock']=$race('channel-disabled',$jobs('advising'),fn()=>$route->update(['mode'=>'disabled','revision'=>$route->revision+1]),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Disabled advising channel left partial request effects.');$route->update(['mode'=>$mode,'revision'=>$route->revision+1]);

    $term=$original->term;$before=$snapshot();$results['term_deactivated_before_lock']=$race('term-disabled',$jobs(),fn()=>$term->update(['is_active'=>false]),['rejected','rejected']);
    facultyIntakeCheck($before===$snapshot(),'Changed term left partial request effects.');$term->update(['is_active'=>true]);

    $payload=$input();$before=$snapshot();
    DB::unprepared("CREATE TRIGGER faculty_intake_fixture_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fictional forced audit failure'");
    try{$blocked=false;try{$service->submit($faculty,$payload);}catch(Illuminate\Database\QueryException $error){facultyIntakeCheck((int)($error->errorInfo[1]??0)===1644,'Unexpected failure code.');$blocked=true;}
        facultyIntakeCheck($blocked && $before===$snapshot(),'Native audit failure did not roll back all request effects.');}
    finally{DB::unprepared('DROP TRIGGER faculty_intake_fixture_audit_failure');}
    $result=['passed'=>true,'engine'=>DB::selectOne('SELECT VERSION() AS v')->v,'races'=>$results,'actual_audit_trigger_rollback'=>true,'fictional_only'=>true];
    facultyIntakeWrite($fixture['directory'].'/concurrency-result.json',$result);echo json_encode(['passed'=>true,'engine'=>$result['engine'],'races'=>count($results),'actual_audit_trigger_rollback'=>true]).PHP_EOL;
    facultyIntakeCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
}catch(Throwable $error){
    if(class_exists(DB::class))while(DB::transactionLevel()>0)DB::rollBack();foreach($processes as $process)if($process->isRunning())$process->stop(1);
    fwrite(STDERR,json_encode(['passed'=>false,'type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException?$error->getMessage():'Faculty intake race check failed.',
        'driver_code'=>$error instanceof Illuminate\Database\QueryException?($error->errorInfo[1]??null):null]).PHP_EOL);exit(1);
}
