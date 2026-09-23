<?php
declare(strict_types=1);

use App\Models\{AcademicTerm,AuditLog,ConsultationRequest,IntakeRoute,StudentAdviserAssignment,User};
use App\Services\{AcademicOfferingService,IntakeEligibilityService,IntakeRoutingService,StudentAdviserAssignmentService};
use Illuminate\Support\Facades\{Artisan,DB,Schema};
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';
$processes=[];
try {
    $manifest=$argv[1] ?? '';$fixture=adviserFixture('mysql',$manifest);
    adviserCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use an empty disposable native fixture.');
    adviserCheck(Artisan::call('migrate',['--force'=>true])===0,'Disposable migration failed.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $admin=User::where('email','admin@consulta.ai')->sole();$other=$admin->replicate();$other->fill(['email'=>'adviser-race-admin@example.test','institutional_id'=>'AD-RACE-ADMIN'])->save();
    $student=User::where('email','student@consulta.ai')->sole();$student2=User::where('email','student2@consulta.ai')->sole();
    $faculty=User::where('email','faculty@consulta.ai')->sole();$faculty2=User::where('email','faculty2@consulta.ai')->sole();
    $term=AcademicTerm::where('is_active',true)->sole();$route=IntakeRoute::where('route_code','faculty_adviser')->sole();
    $roster=app(StudentAdviserAssignmentService::class);$routing=app(IntakeRoutingService::class);
    $race=function(string $name,array $jobs,int $lockUserId,?callable $beforeUnlock=null,array $expected=['rejected','saved']) use($fixture,$manifest,&$processes): array {
        $directory=$fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4));mkdir($directory,0700,true);$processes=[];
        foreach($jobs as $index=>$job) {
            $path=$directory.'/worker-'.$index.'.json';adviserWrite($path,$job);
            $process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$path],$fixture['app_root']);$process->setTimeout(40);$process->start();$processes[]=$process;
        }
        $wait=function(callable $ready,string $message) use(&$processes): void {
            $deadline=microtime(true)+18;while(!$ready()) {
                foreach($processes as $process)adviserCheck($process->isRunning(),'Adviser worker exited early: '.$process->getErrorOutput());
                adviserCheck(microtime(true)<$deadline,$message);usleep(10000);
            }
        };
        $wait(fn()=>is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'),'Adviser workers did not start.');
        $connections=[];foreach([0,1] as $index)$connections[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'),true)['connection_id'];
        adviserCheck($connections[0]!==$connections[1],'Independent native connections are required.');
        DB::beginTransaction();DB::table('users')->where('id',$lockUserId)->lockForUpdate()->first();touch($directory.'/go');
        $wait(function() use($connections): bool {
            $queries=DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections);
            return count(array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),'for update') && str_contains(strtolower((string)$row->INFO),'users')))===2;
        },'Both writers were not observed at actual participant locks.');
        adviserWrite($directory.'/barrier.json',['time'=>microtime(true),'holding_user_id'=>$lockUserId,
            'processes'=>DB::select('SELECT ID,INFO,STATE FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections),
            'assignments_before'=>DB::table('student_adviser_assignments')->get()->toArray()]);
        if($beforeUnlock)$beforeUnlock();
        adviserWrite($directory.'/mutation.json',['time'=>microtime(true),'assignments_after'=>DB::table('student_adviser_assignments')->get()->toArray()]);
        DB::commit();$results=[];
        foreach($processes as $index=>$process) {
            adviserCheck($process->wait()===0,'Adviser race worker failed: '.$process->getErrorOutput());
            $results[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);
        }
        $processes=[];$outcomes=array_column($results,'outcome');sort($outcomes);
        $result=['independent_connections'=>2,'both_writers_observed_at_participant_lock'=>true,'outcomes'=>$results];adviserWrite($directory.'/result.json',$result);
        adviserCheck($outcomes===$expected,'Unexpected outcomes for '.$name.': '.json_encode($outcomes));return $result;
    };
    $assignmentJob=fn($actor,$revision,$teacher)=>['action'=>'assignment','actor_id'=>$actor->id,'student_id'=>$student->id,'term_id'=>$term->id,
        'input'=>['mode'=>'assigned','faculty_user_id'=>$teacher->id,'revision'=>$revision]];
    $requestJob=fn($target,$name,$item=null)=>['action'=>'request','student_id'=>$target->id,'input'=>[
        'study_load_item_id'=>$item,'concern_title'=>'Fictional consultation '.substr(hash('sha256',$name),0,8),'concern_description'=>'Please arrange a general consultation about my academic work.',
        'preferred_mode'=>'Either','privacy_acknowledgment'=>true]];
    $requestSnapshot=function(): array {
        $result=[];foreach(['consultation_requests','consultation_cases','routing_decisions','ai_assessments','system_notifications','case_events'] as $table)
            $result[$table]=DB::table($table)->orderBy('id')->get()->map(fn($row)=>(array)$row)->all();
        return $result;
    };
    $results=[];$auditBefore=AuditLog::count();
    $results['first_create']=$race('first-create',[$assignmentJob($admin,0,$faculty),$assignmentJob($other,0,$faculty2)],$student->id);
    $assignment=StudentAdviserAssignment::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->sole();
    adviserCheck($assignment->revision===1 && AuditLog::count()===$auditBefore+1,'First create duplicated revision or audit.');
    $auditBefore=AuditLog::count();
    $results['same_revision_edit']=$race('same-revision-edit',[$assignmentJob($admin,1,$faculty),$assignmentJob($other,1,$faculty2)],$student->id);
    adviserCheck($assignment->fresh()->revision===2 && AuditLog::count()===$auditBefore+1,'Concurrent edit wrote more than once.');
    $assignment=$roster->save($student,$term,['mode'=>'assigned','faculty_user_id'=>$faculty->id,'revision'=>2],$admin);
    $before=$requestSnapshot();
    $results['assignment_changed_before_submit']=$race('assignment-changed',[$requestJob($student,'assignment one'),$requestJob($student,'assignment two')],$student->id,
        fn()=>$roster->save($student,$term,['mode'=>'assigned','faculty_user_id'=>$faculty2->id,'revision'=>$assignment->revision],$admin),['rejected','rejected']);
    adviserCheck($before===$requestSnapshot(),'Stale assignment submission left partial request records.');
    $before=$requestSnapshot();
    $results['recipient_deactivated_before_submit']=$race('recipient-deactivated',[$requestJob($student,'deactivate one'),$requestJob($student,'deactivate two')],$student->id,function() use($faculty2): void {
        $locked=User::whereKey($faculty2->id)->lockForUpdate()->firstOrFail();
        app(IntakeEligibilityService::class)->mutate($locked,['account_status'=>'inactive'],function() use($locked){$locked->update(['account_status'=>'inactive']);return $locked;});
    },['rejected','rejected']);
    adviserCheck($before===$requestSnapshot(),'Deactivated recipient submission left partial request records.');
    DB::transaction(function() use($faculty2): void {$locked=User::whereKey($faculty2->id)->lockForUpdate()->firstOrFail();app(IntakeEligibilityService::class)->mutate($locked,['account_status'=>'active'],function() use($locked){$locked->update(['account_status'=>'active']);return $locked;});});
    $before=$requestSnapshot();
    $results['global_disabled_before_submit']=$race('global-disabled',[$requestJob($student,'disable one'),$requestJob($student,'disable two')],$student->id,
        fn()=>$routing->saveGlobal($route->fresh(),['mode'=>'disabled','revision'=>$route->fresh()->revision],$admin),['rejected','rejected']);
    adviserCheck($before===$requestSnapshot(),'Disabled route submission left partial request records.');
    $routing->saveGlobal($route->fresh(),['mode'=>'single_eligible','revision'=>$route->fresh()->revision],$admin);
    $assignment=$roster->save($student,$term,['mode'=>'global_default','revision'=>$assignment->fresh()->revision],$admin);
    $before=$requestSnapshot();$routeRevision=$route->fresh()->revision;
    $results['new_single_eligible_member_before_submit']=$race('new-eligible-member',[$requestJob($student,'membership one'),$requestJob($student,'membership two')],$student->id,function() use($admin): void {
        User::whereKey($admin->id)->lockForUpdate()->firstOrFail();
        $attributes=['name'=>'Fictional New Adviser','display_name'=>'Fictional New Adviser','email'=>'adviser-race-new@example.test','institutional_id'=>'AD-RACE-NEW',
            'password'=>'password123','role'=>User::ROLE_FACULTY,'account_status'=>'active','position_title'=>'Faculty Adviser'];
        app(IntakeEligibilityService::class)->mutate(null,$attributes,fn()=>User::create($attributes));
    },['rejected','rejected']);
    adviserCheck($before===$requestSnapshot() && $route->fresh()->revision===$routeRevision+1,'Membership generation race changed requests or failed to advance generation.');
    $routing->saveGlobal($route->fresh(),['mode'=>'assigned','recipient_user_id'=>$faculty->id,'revision'=>$route->fresh()->revision],$admin);
    $before=$requestSnapshot();
    $results['term_changed_before_submit']=$race('term-inactivated',[$requestJob($student,'term one'),$requestJob($student,'term two')],$student->id,
        fn()=>AcademicTerm::whereKey($term->id)->update(['is_active'=>false]),['rejected','rejected']);
    adviserCheck($before===$requestSnapshot(),'Changed term submission left partial request records.');
    AcademicTerm::whereKey($term->id)->update(['is_active'=>true]);
    $originalRequest=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();$item=$originalRequest->studyLoadItem;$offering=$item->classOffering;
    $before=$requestSnapshot();
    $results['subject_instructor_changed_before_submit']=$race('subject-instructor-changed',[$requestJob($student,'subject one',$item->id),$requestJob($student,'subject two',$item->id)],$student->id,
        fn()=>app(AcademicOfferingService::class)->assignInstructor($offering,$faculty2->id,$offering->schedule_revision,$admin),['rejected','rejected']);
    adviserCheck($before===$requestSnapshot(),'Changed class instructor submission left partial request records.');
    $beforeCount=ConsultationRequest::count();
    $results['two_students_unique_references']=$race('two-students',[$requestJob($student,'reference one'),$requestJob($student2,'reference two')],$faculty->id,null,['saved','saved']);
    $saved=$results['two_students_unique_references']['outcomes'];
    adviserCheck(ConsultationRequest::count()===$beforeCount+2 && $saved[0]['request_id']!==$saved[1]['request_id'] && $saved[0]['reference']!==$saved[1]['reference'],'Concurrent requests collided.');
    foreach($saved as $row)adviserCheck(str_ends_with($row['reference'],'-'.str_pad((string)$row['request_id'],4,'0',STR_PAD_LEFT)),'Reference does not use actual inserted ID.');
    $result=['engine'=>DB::selectOne('SELECT VERSION() AS version')->version,'races'=>$results,'no_partial_rejected_requests'=>true,
        'one_revision_and_audit_per_roster_success'=>true,'fictional_only'=>true];
    adviserWrite($fixture['directory'].'/concurrency-result.json',$result);echo json_encode(['passed'=>true,'engine'=>$result['engine'],'races'=>count($results)]).PHP_EOL;
    adviserCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
}catch(Throwable $error) {
    if(class_exists(DB::class))while(DB::transactionLevel()>0)DB::rollBack();foreach($processes as $process)if($process->isRunning())$process->stop(1);
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException
        ?$error->getMessage():'Adviser concurrency fixture check failed.']).PHP_EOL);exit(1);
}
