<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule, ConsultationCase, ConsultationRequest, User};
use App\Services\{ActionPlanService, CaseLifecycleService, OfficeRecordService};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan, DB, Schema};

require __DIR__.'/bootstrap.php';
try {
    $fixture=repeatedAppointmentFixture($argv[1] ?? '',$argv[2] ?? null);
    if (!Schema::hasTable('users')) Artisan::call('migrate',['--force'=>true]);
    repeatedCheck(DB::table('users')->count()===0,'Use an empty disposable fixture after its test suite completes.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $student=User::where('email','student@consulta.ai')->sole();
    $faculty=User::where('email','faculty@consulta.ai')->sole();
    $dean=User::where('email','dean@consulta.ai')->sole();
    $originalCase=ConsultationCase::where('case_number','CASE-DEMO-001')->sole();
    $originalRequest=$originalCase->request;
    foreach (['completed','confirmed','cancelled','no_show'] as $index=>$status) {
        if ($index===0) { $case=$originalCase; $request=$originalRequest; }
        else {
            $request=$originalRequest->replicate(); $request->request_number='MIGRATION-REQ-'.$index; $request->save();
            $case=$originalCase->replicate(); $case->fill(['case_number'=>'MIGRATION-CASE-'.$index,'consultation_request_id'=>$request->id,'current_appointment_id'=>null])->save();
        }
        $start=$status==='confirmed' ? now('UTC')->addDays(2) : now('UTC')->subDays(2+$index);
        $appointment=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'revision'=>4+$index,
            'student_id'=>$student->id,'provider_user_id'=>$faculty->id,'scheduled_start'=>$start,'scheduled_end'=>$start->copy()->addMinutes(30),
            'mode'=>'Face-to-face','location_or_link'=>'Fictional migration room','status'=>$status,'proposed_by'=>$faculty->id,
            'student_confirmed_at'=>in_array($status,['completed','confirmed','no_show'],true) ? $start->copy()->subDay() : null,
            'completed_at'=>$status==='completed' ? $start->copy()->addMinutes(30) : null,
            'cancelled_at'=>$status==='cancelled' ? $start->copy()->subHour() : null,
            'cancellation_reason'=>$status==='cancelled' ? 'Fictional migration cancellation.' : null]);
        $case->update(['current_appointment_id'=>$appointment->id]);
        app(CaseLifecycleService::class)->record($request,$case,$appointment,$faculty,'appointment_proposed','Fictional migration evidence',[],visibility:'student_visible');
    }
    $request=$originalRequest->replicate(); $request->request_number='MIGRATION-NEVER'; $request->save();
    $case=$originalCase->replicate(); $case->fill(['case_number'=>'MIGRATION-NEVER','consultation_request_id'=>$request->id,'current_appointment_id'=>null])->save();
    $plan=app(ActionPlanService::class)->createDraft($originalCase->fresh(),$faculty,['title'=>'Migration encrypted plan marker',
        'items'=>[['text'=>'Migration encrypted task marker','due_on'=>SchoolTime::today()->addDay()->toDateString()]]]);
    $office=app(OfficeRecordService::class)->createDraft($originalCase->fresh(),$dean,['record_type'=>'dean_decision','title'=>'Migration encrypted office marker',
        'outcome'=>'approved','recorded_on'=>SchoolTime::today()->toDateString(),'private_details'=>'Migration private office details marker']);

    $tables=Schema::getTableListing(null, false);
    $snapshot=function(bool $oldOnly=false) use($tables): array {
        $result=[];
        foreach ($tables as $table) {
            $rows=DB::table($table)->get()->map(fn($row)=>(array)$row)->all();
            foreach ($rows as &$row) if ($oldOnly) { if ($table==='appointments') unset($row['meeting_number']); if ($table==='consultation_cases') unset($row['current_appointment_id']); } unset($row);
            usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
            $result[$table]=['count'=>count($rows),'hash'=>hash('sha256',json_encode($rows))];
        }
        ksort($result); return $result;
    };
    $allBefore=$snapshot(); $oldBefore=$snapshot(true);
    $triggerBefore=$fixture['driver']==='sqlite' ? DB::select("SELECT name,sql FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_21_000030_add_repeated_appointments.php';
    $migration->down();
    repeatedCheck(!Schema::hasColumn('appointments','meeting_number') && !Schema::hasColumn('consultation_cases','current_appointment_id'),'Safe rollback did not remove only new columns.');
    repeatedCheck($snapshot(true)===$oldBefore,'Original rows changed on safe rollback.');
    foreach ([['consultation_requests',$originalRequest->id,'assigned_faculty_id'],['consultation_cases',$originalCase->id,'assigned_user_id']] as [$table,$id,$column]) {
        $owner=DB::table($table)->where('id',$id)->value($column);
        DB::table($table)->where('id',$id)->update([$column=>null]);
        $invalidBefore=$snapshot(); $refused=false;
        try { $migration->up(); } catch (RuntimeException) { $refused=true; }
        repeatedCheck($refused && $snapshot()===$invalidBefore && !Schema::hasColumn('appointments','meeting_number')
            && !Schema::hasColumn('consultation_cases','current_appointment_id'),'Null ownership bypassed upgrade preflight or changed schema.');
        DB::table($table)->where('id',$id)->update([$column=>$owner]);
    }
    $migration->up();
    repeatedCheck($snapshot()===$allBefore,'Existing row fields or exact head backfill changed during upgrade.');
    $triggerAfter=$fixture['driver']==='sqlite' ? DB::select("SELECT name,sql FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    repeatedCheck(json_encode($triggerBefore)===json_encode($triggerAfter),'Existing triggers changed.');
    repeatedCheck($plan->fresh()->title==='Migration encrypted plan marker' && $office->fresh()->private_details==='Migration private office details marker','Encrypted content did not survive.');
    repeatedCheck(ConsultationCase::where('case_number','MIGRATION-NEVER')->sole()->current_appointment_id===null,'Never-scheduled case gained a head.');
    foreach (AppointmentSchedule::all() as $appointment) repeatedCheck($appointment->meeting_number===1 && $appointment->consultationCase->current_appointment_id===$appointment->id,'Incorrect meeting1 backfill.');
    $first=AppointmentSchedule::orderBy('id')->firstOrFail();
    DB::table('appointments')->where('id',$first->id)->update(['meeting_number'=>2]);
    $invalidBefore=$snapshot(); $refused=false;
    try { $migration->down(); } catch (RuntimeException) { $refused=true; }
    repeatedCheck($refused && $snapshot()===$invalidBefore && Schema::hasColumn('appointments','meeting_number'),'Non-one singleton rollback changed history.');
    DB::table('appointments')->where('id',$first->id)->update(['meeting_number'=>1]);
    DB::table('consultation_cases')->where('id',$first->consultation_case_id)->update(['current_appointment_id'=>null]);
    $invalidBefore=$snapshot(); $refused=false;
    try { $migration->down(); } catch (RuntimeException) { $refused=true; }
    repeatedCheck($refused && $snapshot()===$invalidBefore && Schema::hasColumn('appointments','meeting_number'),'Missing-head rollback changed history.');
    DB::table('consultation_cases')->where('id',$first->consultation_case_id)->update(['current_appointment_id'=>$first->id]);
    $next=$first->replicate(); $next->fill(['meeting_number'=>2,'revision'=>1,'status'=>'completed'])->save();
    $originalCase->fresh()->update(['current_appointment_id'=>$next->id]);
    $unsafeBefore=$snapshot(); $refused=false;
    try { $migration->down(); } catch (RuntimeException) { $refused=true; }
    repeatedCheck($refused && $snapshot()===$unsafeBefore && Schema::hasColumn('appointments','meeting_number'),'Unsafe rollback changed repeated history.');
    if ($fixture['driver']==='sqlite') {
        repeatedCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check==='ok','SQLite integrity failed.');
        repeatedCheck(DB::select('PRAGMA foreign_key_check')===[],'SQLite foreign keys failed.');
    }
    $version=$fixture['driver']==='sqlite' ? DB::selectOne('SELECT sqlite_version() AS version')->version : DB::selectOne('SELECT VERSION() AS version')->version;
    $result=['engine'=>$version,'original_tables_preserved'=>count($allBefore),'existing_appointment_rows'=>4,'never_scheduled_preserved'=>true,
        'completed_confirmed_cancelled_no_show_preserved'=>true,'all_original_values_and_utc_times_match'=>true,'events_notifications_read_state_match'=>true,
        'encrypted_private_records_decrypt'=>true,'triggers_preserved'=>count($triggerBefore),'exact_head_backfill'=>true,'safe_singleton_rollback'=>true,
        'null_owner_upgrade_refused_before_ddl'=>true,'non_one_singleton_rollback_refused_before_ddl'=>true,'missing_head_rollback_refused_before_ddl'=>true,
        'repeated_history_rollback_refused_before_ddl'=>true,'fictional_only'=>true];
    repeatedWrite($fixture['directory'].'/migration-result.json',$result);
    echo json_encode($result)."\n";
    // Leave only the scoped test schema empty and ready for the next isolated suite.
    if ($fixture['driver']==='mysql') {
        repeatedCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable schema cleanup failed.');
    }
} catch (Throwable $error) {
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Fixture check failed.'])."\n");
    exit(1);
}
