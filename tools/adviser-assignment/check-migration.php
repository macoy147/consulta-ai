<?php
declare(strict_types=1);

use App\Models\{AcademicTerm,AppointmentSchedule,ConsultationCase,StudentAdviserAssignment,User};
use App\Services\{ActionPlanService,CaseLifecycleService};
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan,DB,Schema};

require __DIR__.'/bootstrap.php';
try {
    $fixture=adviserFixture($argv[1] ?? '',$argv[2] ?? null);
    adviserCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use an empty disposable fixture.');
    adviserCheck(Artisan::call('migrate',['--force'=>true])===0,'Disposable migration failed.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $student=User::where('email','student@consulta.ai')->sole();$faculty=User::where('email','faculty@consulta.ai')->sole();
    $admin=User::where('email','admin@consulta.ai')->sole();$term=AcademicTerm::where('is_active',true)->sole();
    $case=ConsultationCase::where('case_number','CASE-DEMO-001')->sole();
    $start=now('UTC')->subDays(2);
    $meeting=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'revision'=>4,
        'student_id'=>$student->id,'provider_user_id'=>$faculty->id,'proposed_by'=>$faculty->id,'status'=>'completed',
        'scheduled_start'=>$start,'scheduled_end'=>$start->copy()->addMinutes(30),'mode'=>'Face-to-face','location_or_link'=>'Fictional adviser migration room',
        'student_confirmed_at'=>$start->copy()->subDay(),'completed_at'=>$start->copy()->addMinutes(30)]);
    $case->update(['current_appointment_id'=>$meeting->id]);
    app(CaseLifecycleService::class)->record($case->request,$case,$meeting,$faculty,'appointment_proposed','Fictional migration event',[],visibility:'student_visible');
    $plan=app(ActionPlanService::class)->createDraft($case->fresh(),$faculty,['title'=>'Adviser migration private plan',
        'items'=>[['text'=>'Adviser migration encrypted task','due_on'=>SchoolTime::today()->addDay()->toDateString()]]]);
    DB::table('system_notifications')->whereNotNull('case_event_id')->update(['read_at'=>now()]);
    $tables=array_values(array_filter(Schema::getTableListing(null,false),fn($table)=>$table!=='student_adviser_assignments'));
    $snapshot=function() use($tables): array {
        $result=[];foreach($tables as $table) {
            $rows=DB::table($table)->get()->map(fn($row)=>(array)$row)->all();
            usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
            $result[$table]=['count'=>count($rows),'hash'=>hash('sha256',json_encode($rows))];
        } ksort($result);return $result;
    };
    $triggers=fn()=>$fixture['driver']==='sqlite' ? DB::select("SELECT name,sql FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $before=$snapshot();$originalTriggers=$triggers();
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_21_000060_create_student_adviser_assignments.php';
    adviserCheck(StudentAdviserAssignment::count()===0,'Migration inferred an adviser roster.');
    $migration->down();adviserCheck(!Schema::hasTable('student_adviser_assignments') && $before===$snapshot(),'Empty rollback changed original data.');
    $migration->up();adviserCheck(StudentAdviserAssignment::count()===0 && $before===$snapshot(),'Additive upgrade changed original values.');
    adviserCheck(json_encode($originalTriggers)===json_encode($triggers()),'Migration changed original triggers.');
    adviserCheck($plan->fresh()->title==='Adviser migration private plan','Private encrypted record failed to decrypt.');
    $row=StudentAdviserAssignment::create(['student_user_id'=>$student->id,'academic_term_id'=>$term->id,'mode'=>'assigned',
        'faculty_user_id'=>$faculty->id,'revision'=>1,'updated_by'=>$admin->id]);
    $rejected=false;try{DB::table('student_adviser_assignments')->where('id',$row->id)->update(['revision'=>0]);}catch(Illuminate\Database\QueryException){$rejected=true;}
    adviserCheck($rejected && $row->fresh()->revision===1,'Positive revision constraint failed.');
    $rejected=false;try{$copy=$row->replicate();$copy->save();}catch(Illuminate\Database\QueryException){$rejected=true;}
    adviserCheck($rejected && StudentAdviserAssignment::count()===1,'Student/term uniqueness failed.');
    $adviserBefore=DB::table('student_adviser_assignments')->get()->toArray();$rejected=false;
    try{$migration->down();}catch(RuntimeException){$rejected=true;}
    adviserCheck($rejected && Schema::hasTable('student_adviser_assignments') && $adviserBefore==DB::table('student_adviser_assignments')->get()->toArray(),'Historical adviser rollback was not safely refused.');
    adviserCheck($before===$snapshot(),'Constraint checks changed original records.');
    if($fixture['driver']==='sqlite') {
        adviserCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check==='ok','SQLite integrity failed.');
        adviserCheck(DB::select('PRAGMA foreign_key_check')===[],'SQLite foreign keys failed.');
    }
    $result=['engine'=>$fixture['driver']==='sqlite'?DB::selectOne('SELECT sqlite_version() AS version')->version:DB::selectOne('SELECT VERSION() AS version')->version,
        'original_tables_preserved'=>count($tables),'new_empty_table'=>true,'triggers_preserved'=>count($originalTriggers),
        'encrypted_records_decrypt'=>true,'utc_history_read_state_preserved'=>true,'safe_empty_rollback'=>true,'history_rollback_refused'=>true,
        'positive_revision_constraint'=>true,'student_term_uniqueness'=>true,'fictional_only'=>true];
    adviserWrite($fixture['directory'].'/migration-result.json',$result);echo json_encode($result).PHP_EOL;
    if($fixture['driver']==='mysql')adviserCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
} catch(Throwable $error) {
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException
        ?$error->getMessage():'Adviser migration fixture check failed.']).PHP_EOL);exit(1);
}
