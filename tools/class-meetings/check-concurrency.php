<?php
declare(strict_types=1);

use App\Models\{AcademicTerm, AuditLog, ClassOffering, FacultyAssignment, Subject, User};
use App\Services\AcademicOfferingService;
use Illuminate\Support\Facades\{Artisan, DB};
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/repeated-appointments/bootstrap.php';
$processes=[];
try {
    $manifest=$argv[1] ?? ''; $fixture=repeatedAppointmentFixture('mysql',$manifest);
    repeatedCheck(DB::table('users')->count()===0,'An empty disposable fixture is required.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $admin=User::where('email','admin@consulta.ai')->sole();
    $otherAdmin=$admin->replicate(); $otherAdmin->fill(['email'=>'class-race-admin@example.test','institutional_id'=>'CLASS-RACE-ADMIN'])->save();
    $faculty=User::where('email','faculty@consulta.ai')->sole();
    $term=AcademicTerm::create(['term_name'=>'Fictional class concurrency term','academic_year'=>'2026-2027','semester'=>'First Semester',
        'start_date'=>'2026-09-01','end_date'=>'2026-12-31','is_active'=>false]);
    $subject=Subject::firstOrFail(); $service=app(AcademicOfferingService::class);
    $block=fn($day,$start,$end)=>['day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,'room_or_link'=>'Fictional class race room','delivery_mode'=>'Face-to-face'];
    $input=fn($code,$meetings,$revision=0)=>['academic_term_id'=>$term->id,'subject_id'=>$subject->id,'edp_code'=>$code,
        'program_code'=>'BSIT','section_code'=>'TEST','status'=>'active','schedule_revision'=>$revision,'meetings'=>$meetings];
    $race=function(string $name,array $jobs,string $lockTable,int $lockId,?callable $beforeUnlock=null,array $expected=['rejected','saved']) use($fixture,$manifest,&$processes): array {
        repeatedCheck(in_array($lockTable,['users','academic_terms'],true),'Unsafe fixture lock table.');
        $directory=$fixture['directory'].'/class-meetings/race-'.$name.'-'.bin2hex(random_bytes(4)); mkdir($directory,0700,true);
        $processes=[];
        foreach($jobs as $index=>$job) {
            $path=$directory.'/worker-'.$index.'.json'; repeatedWrite($path,$job);
            $process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$path],$fixture['app_root']);
            $process->setTimeout(30); $process->start(); $processes[]=$process;
        }
        $wait=function(callable $ready,string $message) use(&$processes): void {
            $deadline=microtime(true)+12;
            while(!$ready()) {
                foreach($processes as $process) repeatedCheck($process->isRunning(),'Class race worker exited early.');
                repeatedCheck(microtime(true)<$deadline,$message); usleep(10000);
            }
        };
        $wait(fn()=>is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'),'Class workers did not start.');
        $ids=[]; foreach([0,1] as $index) $ids[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'),true)['connection_id'];
        repeatedCheck($ids[0]!==$ids[1],'Independent class database connections are required.');
        DB::beginTransaction(); DB::table($lockTable)->where('id',$lockId)->lockForUpdate()->first(); touch($directory.'/go');
        $wait(function() use($ids,$lockTable): bool {
            $queries=DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$ids);
            return count(array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),'for update')
                && str_contains(strtolower((string)$row->INFO),$lockTable)))===2;
        },'Both class writers were not observed at the shared lock.');
        if($beforeUnlock) $beforeUnlock();
        DB::commit(); $results=[];
        foreach($processes as $index=>$process) {
            repeatedCheck($process->wait()===0,'A class race worker failed.');
            $results[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);
        }
        $processes=[];
        $result=['independent_connections'=>2,'both_writers_observed_at_lock'=>true,'outcomes'=>$results]; repeatedWrite($directory.'/result.json',$result);
        $outcomes=array_column($results,'outcome'); sort($outcomes);
        repeatedCheck($outcomes===$expected,'Class race did not produce the expected save/rejection outcomes.');
        return $result;
    };
    $offering=$service->save(new ClassOffering,$input('CLASS-RACE-EDIT',[$block('Monday','09:00','10:00'),$block('Wednesday','13:00','14:00')]),$admin);
    $beforeAudit=AuditLog::count();
    $stale=$race('stale-edit',[
        ['action'=>'save','offering_id'=>$offering->id,'actor_id'=>$admin->id,'input'=>$input($offering->edp_code,[$block('Monday','09:00','10:00'),$block('Wednesday','14:00','15:00')],1)],
        ['action'=>'save','offering_id'=>$offering->id,'actor_id'=>$otherAdmin->id,'input'=>$input($offering->edp_code,[$block('Monday','09:00','10:00'),$block('Friday','14:00','15:00')],1)],
    ],'academic_terms',$term->id);
    repeatedCheck($offering->fresh()->schedule_revision===2 && $offering->meetings()->count()===2 && AuditLog::count()===$beforeAudit+1,'Stale class edit changed data twice.');
    $a=$service->save(new ClassOffering,$input('CLASS-RACE-ASSIGN-A',[$block('Monday','10:00','11:00'),$block('Thursday','14:00','15:00')]),$admin);
    $b=$service->save(new ClassOffering,$input('CLASS-RACE-ASSIGN-B',[$block('Tuesday','10:00','11:00'),$block('Thursday','14:00','15:00')]),$admin);
    $beforeAudit=AuditLog::count();
    $assignment=$race('second-block-instructor',[
        ['action'=>'assign','offering_id'=>$a->id,'actor_id'=>$admin->id,'faculty_id'=>$faculty->id,'revision'=>1],
        ['action'=>'assign','offering_id'=>$b->id,'actor_id'=>$otherAdmin->id,'faculty_id'=>$faculty->id,'revision'=>1],
    ],'users',$faculty->id);
    repeatedCheck(FacultyAssignment::whereIn('class_offering_id',[$a->id,$b->id])->where('is_active',true)->count()===1,'Instructor received conflicting second blocks.');
    repeatedCheck(AuditLog::count()===$beforeAudit+1,'Rejected instructor assignment wrote audit evidence.');
    $revisions=ClassOffering::whereIn('id',[$a->id,$b->id])->pluck('schedule_revision')->sort()->values()->all();
    repeatedCheck($revisions===[1,2],'Rejected instructor assignment changed revision.');
    $beforeAudit=AuditLog::count();
    $availabilityJob=['action'=>'availability','actor_id'=>$faculty->id,'input'=>['day_of_week'=>'Saturday','start_time'=>'18:00','end_time'=>'19:00',
        'slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Fictional concurrency room']];
    $availability=$race('duplicate-availability',[$availabilityJob,$availabilityJob],'users',$faculty->id);
    repeatedCheck(App\Models\FacultyAvailability::where('staff_user_id',$faculty->id)->where('day_of_week','Saturday')->where('start_time','18:00:00')->count()===1,
        'Duplicate faculty availability was created.');
    repeatedCheck(AuditLog::count()===$beforeAudit+1,'Rejected availability wrote audit evidence.');
    $requestRecord=App\Models\ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
    $requestRecord->update(['request_status'=>'faculty_review','reviewed_at'=>now(),'reviewed_by'=>$faculty->id]);
    $enrolledOffering=$requestRecord->studyLoadItem->classOffering;
    $scheduler=app(App\Services\SmartSchedulingService::class);
    $candidate=$scheduler->recommendSlots($requestRecord->fresh(),250)->firstOrFail();
    $meetings=$enrolledOffering->meetings->map(fn($meeting)=>$meeting->only(['day_of_week','start_time','end_time','room_or_link','delivery_mode']))->all();
    $meetings[]=$block($candidate->start->format('l'),$candidate->start->format('H:i:s'),$candidate->end->format('H:i:s'));
    $editInput=$enrolledOffering->only(['academic_term_id','subject_id','edp_code','program_code','section_code','status','schedule_revision'])+['meetings'=>$meetings];
    $beforeClass=$enrolledOffering->getRawOriginal(); $beforeBlocks=$enrolledOffering->meetings->map(fn($row)=>$row->getRawOriginal())->all();
    $beforeAudit=AuditLog::count(); $createdBooking=null;
    $bookingRace=$race('booking-before-class-edit',[
        ['action'=>'save','offering_id'=>$enrolledOffering->id,'actor_id'=>$admin->id,'input'=>$editInput],
        ['action'=>'save','offering_id'=>$enrolledOffering->id,'actor_id'=>$otherAdmin->id,'input'=>$editInput],
    ],'users',$requestRecord->student_id,function() use($scheduler,$requestRecord,$candidate,$faculty,&$createdBooking): void {
        $createdBooking=$scheduler->propose($requestRecord->fresh(),$candidate->key,$faculty,'Fictional booking committed before class edits.',0,0)->fresh()->getRawOriginal();
    },['rejected','rejected']);
    repeatedCheck($beforeClass===$enrolledOffering->fresh()->getRawOriginal()
        && $beforeBlocks===$enrolledOffering->fresh()->meetings->map(fn($row)=>$row->getRawOriginal())->all(),'Rejected class edits changed schedules.');
    repeatedCheck($createdBooking===App\Models\AppointmentSchedule::findOrFail($createdBooking['id'])->getRawOriginal(),'A class edit changed the committed consultation.');
    repeatedCheck(AuditLog::count()===$beforeAudit+1,'Rejected class edits added audits beyond the committed booking.');
    $result=['engine'=>DB::selectOne('SELECT VERSION() AS version')->version,'two_admin_stale_edit'=>$stale,'second_block_instructor_overlap'=>$assignment,
        'duplicate_availability'=>$availability,'booking_committed_before_class_edits'=>$bookingRace,
        'one_revision_and_audit_per_success'=>true,'one_active_instructor_assignment'=>true,'fictional_only'=>true];
    repeatedWrite($fixture['directory'].'/class-meetings/concurrency-result.json',$result); echo json_encode($result)."\n";
    repeatedCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
} catch(Throwable $error) {
    if(class_exists(DB::class)) while(DB::transactionLevel()>0) DB::rollBack();
    foreach($processes as $process) if($process->isRunning()) $process->stop(1);
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),
        'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Class concurrency fixture check failed.'])."\n"); exit(1);
}
