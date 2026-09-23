<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule,AuditLog,ClassOffering,ConsultationRequest,FacultyAssignment,StudyLoad,User};
use App\Services\{AcademicEnrollmentService,AcademicOfferingService,SmartSchedulingService};
use Illuminate\Support\Facades\{Artisan,DB};
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/repeated-appointments/bootstrap.php';
$processes=[];
try {
    $manifest=$argv[1] ?? '';$fixture=repeatedAppointmentFixture('mysql',$manifest);
    repeatedCheck(DB::table('users')->count()===0,'An empty disposable fixture is required.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $admin=User::where('email','admin@consulta.ai')->sole();$other=$admin->replicate();$other->fill(['email'=>'enrollment-race-admin@example.test','institutional_id'=>'EN-ADMIN-2'])->save();
    $student=User::where('email','student@consulta.ai')->sole();$faculty=User::where('email','faculty@consulta.ai')->sole();
    $request=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();$load=$request->studyLoadItem->studyLoad;
    $offering=$request->studyLoadItem->classOffering;
    $freshStudent=$student->replicate();$freshStudent->fill(['email'=>'enrollment-race-student@example.test','institutional_id'=>'00987654'])->save();
    $input=fn($target,$ids,$revision)=>['student_user_id'=>$target->id,'academic_term_id'=>$load->academic_term_id,'enrollment_revision'=>$revision,
        'program_code'=>'BSIT','program_name'=>'Fictional race program','year_level'=>'1','section_code'=>'1A','source_reference'=>'FICTIONAL-RACE-REFERENCE',
        'verified'=>true,'class_offering_ids'=>$ids];
    $race=function(string $name,array $jobs,int $studentId,?callable $beforeUnlock=null,array $expected=['rejected','saved']) use($fixture,$manifest,&$processes): array {
        $directory=$fixture['directory'].'/academic-enrollment/race-'.$name.'-'.bin2hex(random_bytes(4));mkdir($directory,0700,true);$processes=[];
        foreach($jobs as $index=>$job){$path=$directory.'/worker-'.$index.'.json';repeatedWrite($path,$job);$process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$path],$fixture['app_root']);$process->setTimeout(30);$process->start();$processes[]=$process;}
        $wait=function(callable $ready,string $message) use(&$processes): void {$deadline=microtime(true)+12;while(!$ready()){foreach($processes as $process)repeatedCheck($process->isRunning(),'Enrollment worker exited early.');repeatedCheck(microtime(true)<$deadline,$message);usleep(10000);}};
        $wait(fn()=>is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'),'Enrollment workers did not start.');
        $connections=[];foreach([0,1] as $index)$connections[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'),true)['connection_id'];
        repeatedCheck($connections[0]!==$connections[1],'Independent database connections are required.');
        DB::beginTransaction();DB::table('users')->where('id',$studentId)->lockForUpdate()->first();touch($directory.'/go');
        $wait(function() use($connections): bool {$queries=DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections);
            return count(array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),'for update') && str_contains(strtolower((string)$row->INFO),'users')))===2;
        },'Both enrollment writers were not observed at the participant lock.');
        if($beforeUnlock)$beforeUnlock();DB::commit();$results=[];
        foreach($processes as $index=>$process){repeatedCheck($process->wait()===0,'Enrollment race worker failed.');$results[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);}
        $processes=[];$outcomes=array_column($results,'outcome');sort($outcomes);
        $result=['independent_connections'=>2,'both_writers_observed_at_lock'=>true,'outcomes'=>$results];repeatedWrite($directory.'/result.json',$result);
        repeatedCheck($outcomes===$expected,'Enrollment race did not produce expected outcomes.');return $result;
    };
    $auditBefore=AuditLog::count();
    $first=$race('first-create',[
        ['actor_id'=>$admin->id,'input'=>$input($freshStudent,[$offering->id],0)],
        ['actor_id'=>$other->id,'input'=>$input($freshStudent,[$offering->id],0)],
    ],$freshStudent->id);
    $created=StudyLoad::where('student_user_id',$freshStudent->id)->sole();
    repeatedCheck($created->enrollment_revision===1 && $created->items()->count()===1 && AuditLog::count()===$auditBefore+1,'First-create race duplicated enrollment or audit.');
    $auditBefore=AuditLog::count();
    $edit=$race('manual-versus-merge',[
        ['actor_id'=>$admin->id,'enrollment_id'=>$created->id,'input'=>$input($freshStudent,[$offering->id],1)],
        ['actor_id'=>$other->id,'enrollment_id'=>$created->id,'input'=>$input($freshStudent,[$offering->id],1),'merge'=>true],
    ],$freshStudent->id);
    repeatedCheck($created->fresh()->enrollment_revision===2 && AuditLog::count()===$auditBefore+1,'Concurrent manual/import edit wrote more than once.');
    $request->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$faculty->id]);
    $scheduler=app(SmartSchedulingService::class);$candidate=$scheduler->recommendSlots($request->fresh(),250)->firstOrFail();
    $classService=app(AcademicOfferingService::class);
    $newClass=$classService->save(new ClassOffering,['academic_term_id'=>$load->academic_term_id,'subject_id'=>$offering->subject_id,'edp_code'=>'EN-RACE-NEW',
        'program_code'=>'BSIT','section_code'=>'1A','status'=>'active','schedule_revision'=>0,
        'meetings'=>[['day_of_week'=>$candidate->start->format('l'),'start_time'=>$candidate->start->format('H:i:s'),'end_time'=>$candidate->end->format('H:i:s'),
            'room_or_link'=>'Fictional enrollment race class','delivery_mode'=>'Face-to-face']]],$admin);
    $teacher=$faculty->replicate();$teacher->fill(['email'=>'enrollment-race-faculty@example.test','institutional_id'=>'EN-FACULTY-OTHER'])->save();
    $newClass=$classService->assignInstructor($newClass,$teacher->id,1,$admin);
    $before=$load->fresh()->getAttributes();$items=$load->items()->get()->map->getAttributes()->all();$auditBefore=AuditLog::count();$appointment=null;
    $booking=$race('booking-before-enrollment',[
        ['actor_id'=>$admin->id,'enrollment_id'=>$load->id,'input'=>$input($student,[$newClass->id],$load->enrollment_revision),'merge'=>true],
        ['actor_id'=>$other->id,'enrollment_id'=>$load->id,'input'=>$input($student,[$newClass->id],$load->enrollment_revision),'merge'=>true],
    ],$student->id,function() use($scheduler,$request,$candidate,$faculty,&$appointment): void {
        $appointment=$scheduler->propose($request->fresh(),$candidate->key,$faculty,'Fictional booked before enrollment.',0,0)->fresh()->getAttributes();
    },['rejected','rejected']);
    repeatedCheck($before===$load->fresh()->getAttributes() && $items===$load->items()->get()->map->getAttributes()->all(),'Rejected enrollment changed existing load or items.');
    repeatedCheck($appointment===AppointmentSchedule::findOrFail($appointment['id'])->getAttributes(),'Enrollment changed the committed consultation.');
    repeatedCheck(AuditLog::count()===$auditBefore+1,'Rejected enrollment added audits beyond the booked consultation.');
    $block=$newClass->meetings()->sole();$term=$load->term;
    $document=['fields'=>['student_name'=>$freshStudent->name,'student_id'=>$freshStudent->institutional_id,'program'=>'BSIT','year_level'=>'1',
        'section'=>'1A','semester'=>$term->semester,'school_year'=>$term->academic_year,'enrollment_status'=>'OFFICIALLY ENROLLED'],
        'subjects'=>[['edp_code'=>$newClass->edp_code,'subject_code'=>$newClass->subject->subject_code,'type'=>'','units'=>'3','days'=>$block->day_of_week,
            'time'=>$block->start_time.' - '.$block->end_time,'room'=>$block->room_or_link]],'truncated'=>false,'is_sample'=>false];
    $preview=app(App\Services\StudyLoadImportMatcher::class)->preview($freshStudent,$document);repeatedCheck($preview['ready'],'Fictional concurrency preview was not ready.');
    $before=$created->fresh()->getAttributes();$beforeItems=$created->items()->get()->map->getAttributes()->all();$auditBefore=AuditLog::count();
    $job=fn($actor,$preview)=>['actor_id'=>$actor->id,'enrollment_id'=>$created->id,'input'=>$input($freshStudent,[$newClass->id],2),'merge'=>true,'preview'=>$preview];
    $reference=$race('reference-changed-before-import',[$job($admin,$preview),$job($other,$preview)],$freshStudent->id,function() use($block): void {
        DB::table('class_offering_meetings')->where('id',$block->id)->update(['room_or_link'=>'Changed fictional room after preview']);
    },['rejected','rejected']);
    foreach($reference['outcomes'] as $outcome)repeatedCheck(in_array('preview_token',$outcome['fields'] ?? [],true),'Changed reference bypassed locked fingerprint.');
    repeatedCheck($before===$created->fresh()->getAttributes() && $beforeItems===$created->items()->get()->map->getAttributes()->all()
        && AuditLog::count()===$auditBefore,'Stale reference import wrote enrollment or audit.');
    $newTeacher=$teacher->replicate();$newTeacher->fill(['email'=>'enrollment-race-reassigned@example.test','institutional_id'=>'EN-REASSIGNED'])->save();
    $preview=app(App\Services\StudyLoadImportMatcher::class)->preview($freshStudent,$document);repeatedCheck($preview['ready'],'Updated fictional preview was not ready.');
    $instructor=$race('instructor-changed-before-import',[$job($admin,$preview),$job($other,$preview)],$freshStudent->id,function() use($newClass,$newTeacher): void {
        DB::table('faculty_assignments')->where('class_offering_id',$newClass->id)->where('is_active',true)->update(['faculty_user_id'=>$newTeacher->id]);
    },['rejected','rejected']);
    repeatedCheck($before===$created->fresh()->getAttributes() && $beforeItems===$created->items()->get()->map->getAttributes()->all()
        && AuditLog::count()===$auditBefore,'Changed instructor import wrote enrollment or audit.');
    $result=['engine'=>DB::selectOne('SELECT VERSION() AS version')->version,'first_create'=>$first,'manual_versus_merge'=>$edit,'booking_before_enrollment'=>$booking,
        'reference_changed_before_import'=>$reference,'instructor_changed_before_import'=>$instructor,
        'one_revision_and_audit_per_success'=>true,'existing_items_and_booking_preserved'=>true,'fictional_only'=>true];
    repeatedWrite($fixture['directory'].'/academic-enrollment/concurrency-result.json',$result);echo json_encode($result)."\n";
    repeatedCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
}catch(Throwable $error){
    if(class_exists(DB::class))while(DB::transactionLevel()>0)DB::rollBack();foreach($processes as $process)if($process->isRunning())$process->stop(1);
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException
        ? $error->getMessage() : 'Enrollment concurrency fixture check failed.'])."\n");exit(1);
}
