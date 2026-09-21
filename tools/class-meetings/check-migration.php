<?php
declare(strict_types=1);

use App\Models\{AppointmentSchedule, ClassOffering, ConsultationCase, User};
use App\Services\{ActionPlanService, CaseLifecycleService, OfficeRecordService};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan, DB, Schema};

require dirname(__DIR__).'/repeated-appointments/bootstrap.php';
try {
    $fixture=repeatedAppointmentFixture($argv[1] ?? '',$argv[2] ?? null);
    repeatedCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use an empty disposable fixture.');
    repeatedCheck(Artisan::call('migrate',['--force'=>true])===0,'Disposable migration failed.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $student=User::where('email','student@consulta.ai')->sole();
    $faculty=User::where('email','faculty@consulta.ai')->sole();
    $dean=User::where('email','dean@consulta.ai')->sole();
    $case=ConsultationCase::where('case_number','CASE-DEMO-001')->sole();
    $template=ClassOffering::firstOrFail();
    foreach (['Tuesday','Thursday','Saturday','Sunday'] as $index=>$day) {
        $offering=$template->replicate();
        $offering->fill(['edp_code'=>'000'.($index+1).'-MIGRATION','day_of_week'=>$day,'start_time'=>'00:00:00','end_time'=>'00:30:29',
            'room_or_link'=>$index%2 ? null : 'Fictional room Ω','delivery_mode'=>$index%2 ? 'Online' : 'Hybrid',
            'status'=>$index%2 ? 'inactive' : 'active','schedule_revision'=>1])->save();
    }
    // Explicit fictional setup: exactly one byte-preserving projection block for every offering.
    foreach (ClassOffering::all() as $offering) {
        $offering->meetings()->delete();
        DB::table('class_offering_meetings')->insert(['class_offering_id'=>$offering->id,'position'=>1,
            'day_of_week'=>$offering->day_of_week,'start_time'=>$offering->start_time,'end_time'=>$offering->end_time,
            'room_or_link'=>$offering->room_or_link,'delivery_mode'=>$offering->delivery_mode,
            'created_at'=>$offering->getRawOriginal('created_at'),'updated_at'=>$offering->getRawOriginal('updated_at')]);
    }
    foreach (['completed','confirmed'] as $index=>$status) {
        $start=$index ? now('UTC')->addDays(2) : now('UTC')->subDays(2);
        $meeting=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>$index+1,'revision'=>$index+4,
            'student_id'=>$student->id,'provider_user_id'=>$faculty->id,'proposed_by'=>$faculty->id,'status'=>$status,
            'scheduled_start'=>$start,'scheduled_end'=>$start->copy()->addMinutes(30),'mode'=>'Face-to-face','location_or_link'=>'Fictional migration consultation',
            'student_confirmed_at'=>$start->copy()->subDay(),'completed_at'=>$index ? null : $start->copy()->addMinutes(30)]);
        $case->update(['current_appointment_id'=>$meeting->id]);
        app(CaseLifecycleService::class)->record($case->request,$case,$meeting,$faculty,'appointment_proposed','Fictional migration event',[],visibility:'student_visible');
    }
    $plan=app(ActionPlanService::class)->createDraft($case->fresh(),$faculty,['title'=>'Class-migration encrypted plan',
        'items'=>[['text'=>'Class-migration encrypted task','due_on'=>SchoolTime::today()->addDay()->toDateString()]]]);
    $office=app(OfficeRecordService::class)->createDraft($case->fresh(),$dean,['record_type'=>'dean_decision','title'=>'Class-migration encrypted office',
        'outcome'=>'approved','recorded_on'=>SchoolTime::today()->toDateString(),'private_details'=>'Class-migration private marker']);
    DB::table('system_notifications')->whereNotNull('case_event_id')->update(['read_at'=>now()]);
    $directory=$fixture['directory'].'/class-meetings'; if (!is_dir($directory)) mkdir($directory,0700,true);
    $tables=Schema::getTableListing(null,false);
    $snapshot=function(bool $originalOnly=false) use($tables): array {
        $result=[];
        foreach ($tables as $table) {
            if ($originalOnly && $table==='class_offering_meetings') continue;
            $rows=DB::table($table)->get()->map(fn($row)=>(array)$row)->all();
            foreach ($rows as &$row) if ($originalOnly && $table==='class_offerings') unset($row['schedule_revision']); unset($row);
            usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
            $result[$table]=['count'=>count($rows),'hash'=>hash('sha256',json_encode($rows))];
        }
        ksort($result); return $result;
    };
    $triggers=fn()=>$fixture['driver']==='sqlite'
        ? DB::select("SELECT name,sql FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $originalBefore=$snapshot(true); $triggerBefore=$triggers();
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_21_000040_add_class_offering_meetings.php';
    $migration->down();
    repeatedCheck(!Schema::hasTable('class_offering_meetings') && !Schema::hasColumn('class_offerings','schedule_revision'),'Safe singleton rollback failed.');
    repeatedCheck($originalBefore===$snapshot(true),'Safe rollback changed original values.');
    $originalRow=(array)DB::table('class_offerings')->where('id',$template->id)->first();
    foreach ([['day_of_week'=>'Unknown'],['start_time'=>'25:00:00'],['end_time'=>$originalRow['start_time']]] as $invalid) {
        DB::table('class_offerings')->where('id',$template->id)->update($invalid);
        $invalidBefore=$snapshot(true); $refused=false;
        try { $migration->up(); } catch (RuntimeException) { $refused=true; }
        repeatedCheck($refused && !Schema::hasTable('class_offering_meetings') && !Schema::hasColumn('class_offerings','schedule_revision')
            && $invalidBefore===$snapshot(true),'Malformed legacy schedule was changed or bypassed preflight.');
        DB::table('class_offerings')->where('id',$template->id)->update($originalRow);
    }
    $migration->up();
    repeatedCheck($originalBefore===$snapshot(true),'Upgrade changed original table rows, clocks, notes or timestamps.');
    repeatedCheck(json_encode($triggerBefore)===json_encode($triggers()),'Original database triggers changed.');
    repeatedCheck(ClassOffering::count()===DB::table('class_offering_meetings')->count(),'Backfill changed class count.');
    foreach (ClassOffering::with('meetings')->get() as $offering) {
        repeatedCheck($offering->schedule_revision===1 && $offering->meetings->count()===1 && $offering->meetings->first()->position===1,'Backfill identity/revision mismatch.');
        foreach (['day_of_week','start_time','end_time','room_or_link','delivery_mode','created_at','updated_at'] as $field) {
            repeatedCheck($offering->getRawOriginal($field)===$offering->meetings->first()->getRawOriginal($field),'A backfilled field changed.');
        }
    }
    repeatedCheck($plan->fresh()->title==='Class-migration encrypted plan' && $office->fresh()->private_details==='Class-migration private marker','Encrypted records did not decrypt.');
    $assertRefusal=function() use($migration,$snapshot): void {
        $before=$snapshot(); $refused=false;
        try { $migration->down(); } catch (RuntimeException) { $refused=true; }
        repeatedCheck($refused && $before===$snapshot() && Schema::hasTable('class_offering_meetings')
            && Schema::hasColumn('class_offerings','schedule_revision'),'Unsafe rollback changed data or schema.');
    };
    $first=(array)DB::table('class_offering_meetings')->where('class_offering_id',$template->id)->first();
    DB::table('class_offering_meetings')->where('id',$first['id'])->delete(); $assertRefusal();
    DB::table('class_offering_meetings')->insert($first);
    DB::table('class_offering_meetings')->where('id',$first['id'])->update(['position'=>2]); $assertRefusal();
    DB::table('class_offering_meetings')->where('id',$first['id'])->update(['position'=>1]);
    DB::table('class_offering_meetings')->where('id',$first['id'])->update(['room_or_link'=>'Different normalized room']); $assertRefusal();
    DB::table('class_offering_meetings')->where('id',$first['id'])->update(['room_or_link'=>$first['room_or_link']]);
    $second=$first; unset($second['id']); $second['position']=2; $second['day_of_week']='Sunday'; $second['start_time']='23:00:00'; $second['end_time']='23:30:00';
    DB::table('class_offering_meetings')->insert($second); $assertRefusal();
    if ($fixture['driver']==='sqlite') {
        repeatedCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check==='ok','SQLite integrity failed.');
        repeatedCheck(DB::select('PRAGMA foreign_key_check')===[],'SQLite foreign keys failed.');
    }
    $result=['engine'=>$fixture['driver']==='sqlite' ? DB::selectOne('SELECT sqlite_version() AS version')->version : DB::selectOne('SELECT VERSION() AS version')->version,
        'original_tables_preserved'=>count($originalBefore),'new_total_tables'=>count($tables),'backfilled_offerings'=>ClassOffering::count(),
        'seven_weekdays_modes_leading_zero_edp_null_room_and_seconds_preserved'=>true,'appointment_history_utc_events_notices_unchanged'=>true,
        'enrollment_item_and_faculty_assignment_identity_unchanged'=>true,'encrypted_records_decrypt'=>true,'triggers_preserved'=>count($triggerBefore),
        'safe_single_block_rollback'=>true,'invalid_legacy_upgrade_refused_before_ddl'=>true,
        'missing_non_one_divergent_and_multiple_block_rollback_refused'=>true,'fictional_only'=>true];
    repeatedWrite($directory.'/migration-result.json',$result); echo json_encode($result)."\n";
    if ($fixture['driver']==='mysql') repeatedCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
} catch (Throwable $error) {
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),
        'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException ? $error->getMessage() : 'Class migration fixture check failed.'])."\n");
    exit(1);
}
