<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule, CaseEvent, ConsultationCase, ConsultationRequest, StudyLoadItem, SystemNotification, User};
use App\Services\SmartSchedulingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\{Artisan, DB};
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';
$processes = [];
try {
    $manifest = $argv[1] ?? '';
    $fixture = repeatedAppointmentFixture('mysql', $manifest);
    repeatedCheck(DB::table('users')->count()===0, 'An empty disposable fixture is required.');
    Carbon::setTestNow(Carbon::parse('2026-09-21 08:00:00', 'UTC'));
    Artisan::call('db:seed', ['--class'=>Database\Seeders\ConsultaDemoSeeder::class, '--force'=>true]);
    $faculty = User::where('email','faculty@consulta.ai')->sole();
    $template = ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
    $caseTemplate = $template->consultationCase;
    $makeCase = function(string $name, User $student, ?User $provider = null) use($template,$caseTemplate,$faculty): array {
        $provider ??= $faculty;
        $request = $template->replicate();
        $request->fill(['request_number'=>'RACE-'.$name, 'student_id'=>$student->id, 'request_status'=>'follow_up',
            'reviewed_at'=>now(), 'reviewed_by'=>$provider->id, 'assigned_faculty_id'=>$provider->id, 'faculty_note'=>'Original fictional review note.',
            'study_load_item_id'=>StudyLoadItem::whereHas('studyLoad', fn($q)=>$q->where('student_user_id',$student->id))->firstOrFail()->id])->save();
        $case = $caseTemplate->replicate();
        $case->fill(['case_number'=>'RACE-'.$name, 'consultation_request_id'=>$request->id, 'student_id'=>$student->id,
            'case_status'=>'in_progress', 'closed_at'=>null, 'assigned_user_id'=>$provider->id, 'current_appointment_id'=>null])->save();
        $meeting = AppointmentSchedule::create(['consultation_case_id'=>$case->id, 'meeting_number'=>1, 'revision'=>3,
            'student_id'=>$student->id, 'provider_user_id'=>$provider->id, 'scheduled_start'=>now()->subDays(2),
            'scheduled_end'=>now()->subDays(2)->addMinutes(30), 'status'=>'completed', 'mode'=>'Face-to-face',
            'location_or_link'=>'Fictional race room', 'proposed_by'=>$provider->id, 'student_confirmed_at'=>now()->subDays(3),
            'completed_at'=>now()->subDays(2)->addMinutes(30)]);
        $case->update(['current_appointment_id'=>$meeting->id]);
        return [$request,$case,$meeting];
    };
    $runRace = function(string $name, array $jobs, ?int $lockUserId = null, ?callable $beforeUnlock = null) use($fixture,$manifest,$faculty,&$processes): array {
        $directory=$fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4)); mkdir($directory,0700,true);
        $processes=[];
        foreach ($jobs as $index=>$job) {
            $jobPath=$directory.'/worker-'.$index.'.json'; repeatedWrite($jobPath,$job);
            $process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$jobPath],$fixture['app_root']);
            $process->setTimeout(30); $process->start(); $processes[]=$process;
        }
        $waitFor = function(callable $condition, string $message) use(&$processes): void {
            $deadline=microtime(true)+12;
            while (!$condition()) {
                foreach ($processes as $process) repeatedCheck($process->isRunning(), 'A race worker exited before its checkpoint.');
                repeatedCheck(microtime(true)<$deadline,$message); usleep(10000);
            }
        };
        $waitFor(fn()=>is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'),'Race readiness timed out.');
        $ids=[]; foreach ([0,1] as $index) $ids[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'),true)['connection_id'];
        repeatedCheck($ids[0]!==$ids[1], 'Workers must have independent database connections.');
        // Hold the common participant row until both independent writers are visibly waiting on their lock query.
        DB::beginTransaction(); User::whereKey($lockUserId ?? $faculty->id)->lockForUpdate()->firstOrFail();
        touch($directory.'/go');
        $waitFor(fn()=>is_file($directory.'/worker-0.attempt.json') && is_file($directory.'/worker-1.attempt.json'),'Concurrent attempts timed out.');
        $waitFor(function() use($ids): bool {
            $queries=DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$ids);
            return count(array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),'for update')
                && str_contains(strtolower((string)$row->INFO),'users')))===2;
        },'The two independent writers did not overlap at the participant lock.');
        if ($beforeUnlock) $beforeUnlock();
        DB::commit();
        $results=[];
        foreach ($processes as $index=>$process) {
            repeatedCheck($process->wait()===0, 'A concurrency worker failed.');
            $results[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);
        }
        $processes=[];
        $result=['independent_connections'=>2,'both_writers_observed_at_lock'=>true,'outcomes'=>$results];
        repeatedWrite($directory.'/result.json',$result);
        return $result;
    };
    $job = fn($case,$meeting,$key)=>['case_id'=>$case->id,'actor_id'=>$case->assigned_user_id,'candidate_key'=>$key,
        'expected_head_id'=>$meeting->id,'expected_revision'=>$meeting->revision];
    $assertOne = function(array $result): void {
        $outcomes=array_column($result['outcomes'],'outcome'); sort($outcomes);
        repeatedCheck($outcomes===['created','rejected'], 'Concurrent writers did not produce exactly one success and one rejection.');
        $rejected=current(array_filter($result['outcomes'],fn($r)=>$r['outcome']==='rejected'));
        repeatedCheck($rejected['status']===422, 'The losing writer did not receive a validation rejection.');
    };
    [$request,$case,$meeting]=$makeCase('SAME-CASE',User::where('email','student@consulta.ai')->sole());
    $row=$meeting->fresh()->getRawOriginal();
    $candidate=app(SmartSchedulingService::class)->recommendFollowUpSlots($request->fresh(),250)->firstOrFail();
    $sameCase=$runRace('same-case',[$job($case,$meeting,$candidate->key),$job($case,$meeting,$candidate->key)]); $assertOne($sameCase);
    repeatedCheck($case->appointments()->count()===2 && $case->fresh()->appointment->meeting_number===2, 'Duplicate same-case follow-ups were created.');
    repeatedCheck($row===$meeting->fresh()->getRawOriginal(), 'Previous meeting changed during race.');
    repeatedCheck(CaseEvent::where('consultation_case_id',$case->id)->where('event_type','appointment_proposed')->count()===1, 'Race produced duplicate events.');
    repeatedCheck(SystemNotification::where('consultation_case_id',$case->id)->where('notification_type','case')->count()===1, 'Race produced duplicate notifications.');
    [$requestA,$caseA,$meetingA]=$makeCase('SHARED-PROVIDER-A',User::where('email','student2@consulta.ai')->sole());
    [$requestB,$caseB,$meetingB]=$makeCase('SHARED-PROVIDER-B',User::where('email','student3@consulta.ai')->sole());
    $rows=[$meetingA->fresh()->getRawOriginal(),$meetingB->fresh()->getRawOriginal()];
    $candidate=app(SmartSchedulingService::class)->recommendFollowUpSlots($requestA->fresh(),250)->firstOrFail();
    repeatedCheck(app(SmartSchedulingService::class)->recommendFollowUpSlots($requestB->fresh(),250)->contains('key',$candidate->key),'Shared slot unavailable to both fixture students.');
    $sharedProvider=$runRace('shared-provider',[$job($caseA,$meetingA,$candidate->key),$job($caseB,$meetingB,$candidate->key)]); $assertOne($sharedProvider);
    repeatedCheck(AppointmentSchedule::whereIn('consultation_case_id',[$caseA->id,$caseB->id])->count()===3, 'Provider race created two follow-ups.');
    repeatedCheck($rows===[$meetingA->fresh()->getRawOriginal(),$meetingB->fresh()->getRawOriginal()], 'Historical meetings changed during provider race.');
    repeatedCheck(AppointmentSchedule::where('provider_user_id',$faculty->id)->where('scheduled_start',$candidate->start->copy()->utc())
        ->whereIn('status',App\Services\CaseLifecycleService::ACTIVE_APPOINTMENTS)->count()===1,'Provider was double booked.');
    $sharedStudentUser=User::where('email','student4@consulta.ai')->sole();
    [$requestC,$caseC,$meetingC]=$makeCase('SHARED-STUDENT-A',$sharedStudentUser);
    [$requestD,$caseD,$meetingD]=$makeCase('SHARED-STUDENT-B',$sharedStudentUser,User::where('email','faculty2@consulta.ai')->sole());
    $candidateC=app(SmartSchedulingService::class)->recommendFollowUpSlots($requestC->fresh(),250)->firstOrFail();
    $candidateD=app(SmartSchedulingService::class)->recommendFollowUpSlots($requestD->fresh(),250)->first(fn($slot)=>$slot->start->eq($candidateC->start));
    repeatedCheck($candidateD!==null,'Common slot unavailable to both fixture providers.');
    $rows=[$meetingC->fresh()->getRawOriginal(),$meetingD->fresh()->getRawOriginal()];
    $sharedStudent=$runRace('shared-student',[$job($caseC,$meetingC,$candidateC->key),$job($caseD,$meetingD,$candidateD->key)],$sharedStudentUser->id); $assertOne($sharedStudent);
    repeatedCheck(AppointmentSchedule::whereIn('consultation_case_id',[$caseC->id,$caseD->id])->count()===3, 'Student race created two follow-ups.');
    repeatedCheck($rows===[$meetingC->fresh()->getRawOriginal(),$meetingD->fresh()->getRawOriginal()], 'Historical meetings changed during student race.');
    repeatedCheck(AppointmentSchedule::where('student_id',$sharedStudentUser->id)->where('scheduled_start',$candidateC->start->copy()->utc())
        ->whereIn('status',App\Services\CaseLifecycleService::ACTIVE_APPOINTMENTS)->count()===1,'Student was double booked.');
    $invalidation=[];
    foreach (['availability','class','term','class_insert'] as $kind) {
        [$requestE,$caseE,$meetingE]=$makeCase('INVALIDATION-'.strtoupper($kind),User::where('email','student5@consulta.ai')->sole());
        $offering=App\Models\ClassOffering::findOrFail($requestE->studyLoadItem->class_offering_id);
        $term=App\Models\AcademicTerm::findOrFail($offering->academic_term_id);
        $offeringBefore=$offering->getRawOriginal(); $termBefore=$term->getRawOriginal();
        $secondBlock=null;
        if (in_array($kind,['class','term'],true)) {
            $secondBlock=$offering->meetings()->create(['position'=>2,'day_of_week'=>'Sunday','start_time'=>'07:00:00','end_time'=>'07:30:00',
                'room_or_link'=>'Fictional second-block room','delivery_mode'=>'Face-to-face']);
        }
        if ($kind==='term') $term->update(['is_active'=>false]);
        $slot=app(SmartSchedulingService::class)->recommendFollowUpSlots($requestE->fresh(),250)->firstOrFail();
        $window=App\Models\FacultyAvailability::findOrFail($slot->availability_id);
        if ($kind==='term') $secondBlock->update(['day_of_week'=>$slot->start->format('l'),'start_time'=>$slot->start->format('H:i:s'),'end_time'=>$slot->end->format('H:i:s')]);
        $result=$runRace('invalidation-'.$kind,[$job($caseE,$meetingE,$slot->key),$job($caseE,$meetingE,$slot->key)],$faculty->id,
            function() use($kind,$window,$offering,$term,$slot,$secondBlock): void {
                if ($kind==='availability') $window->update(['is_active'=>false]);
                elseif ($kind==='class') $secondBlock->update(['day_of_week'=>$slot->start->format('l'),'start_time'=>$slot->start->format('H:i:s'),'end_time'=>$slot->end->format('H:i:s')]);
                elseif ($kind==='class_insert') $offering->meetings()->create(['position'=>2,'day_of_week'=>$slot->start->format('l'),
                    'start_time'=>$slot->start->format('H:i:s'),'end_time'=>$slot->end->format('H:i:s'),
                    'room_or_link'=>'Fictional newly added block','delivery_mode'=>'Face-to-face']);
                else $term->update(['is_active'=>true]);
            });
        repeatedCheck(array_column($result['outcomes'],'outcome')===['rejected','rejected'],'A candidate survived a committed '.$kind.' change.');
        repeatedCheck($caseE->appointments()->count()===1 && $caseE->fresh()->current_appointment_id===$meetingE->id,'Invalidated slot changed the appointment head.');
        $invalidation[$kind]=$result;
        $offering->meetings()->where('position',2)->delete();
        $window->update(['is_active'=>true]);
        DB::table('class_offerings')->where('id',$offering->id)->update($offeringBefore);
        DB::table('academic_terms')->where('id',$term->id)->update($termBefore);
    }
    $result=['engine'=>DB::selectOne('SELECT VERSION() AS version')->version,'same_case'=>$sameCase,'shared_provider'=>$sharedProvider,'shared_student'=>$sharedStudent,
        'committed_candidate_invalidation'=>$invalidation,
        'exactly_one_new_meeting_each'=>true,'previous_meetings_unchanged'=>true,'duplicate_event_notification_prevented'=>true,'no_double_booking'=>true,'fictional_only'=>true];
    repeatedWrite($fixture['directory'].'/concurrency-result.json',$result); echo json_encode($result)."\n";
    repeatedCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable schema cleanup failed.');
} catch (Throwable $error) {
    if (class_exists(DB::class)) while (DB::transactionLevel()>0) DB::rollBack();
    foreach ($processes as $process) if ($process->isRunning()) $process->stop(1);
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Concurrent fixture check failed.'])."\n");
    exit(1);
}
