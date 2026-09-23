<?php
declare(strict_types=1);

use App\Models\{ActionPlan, ClassOffering, ConsultationCase, StudyLoad, User};
use App\Services\ActionPlanService;
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{Artisan,DB,Schema};

require dirname(__DIR__).'/repeated-appointments/bootstrap.php';
try {
    $fixture=repeatedAppointmentFixture($argv[1] ?? '',$argv[2] ?? null);
    repeatedCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use an empty disposable fixture.');
    repeatedCheck(Artisan::call('migrate',['--force'=>true])===0,'Disposable migration failed.');
    Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    $case=ConsultationCase::where('case_number','CASE-DEMO-001')->sole();
    $faculty=User::where('email','faculty@consulta.ai')->sole();
    $plan=app(ActionPlanService::class)->createDraft($case,$faculty,['title'=>'Enrollment migration private plan',
        'items'=>[['text'=>'Enrollment migration private task','due_on'=>SchoolTime::today()->addDay()->toDateString()]]]);
    $directory=$fixture['directory'].'/academic-enrollment';if(!is_dir($directory))mkdir($directory,0700,true);
    $tables=Schema::getTableListing(null,false);
    $snapshot=function(bool $originalOnly=true) use($tables): array {
        $result=[];
        foreach($tables as $table) {
            $rows=DB::table($table)->get()->map(fn($row)=>(array)$row)->all();
            foreach($rows as &$row)if($originalOnly && $table==='study_loads')unset($row['enrollment_revision']);unset($row);
            usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
            $result[$table]=['count'=>count($rows),'hash'=>hash('sha256',json_encode($rows))];
        }
        ksort($result);return $result;
    };
    $triggers=fn()=>$fixture['driver']==='sqlite' ? DB::select("SELECT name,sql FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $before=$snapshot();$originalTriggers=$triggers();$load=StudyLoad::firstOrFail();
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_21_000050_add_enrollment_revision.php';
    $migration->down();
    repeatedCheck(!Schema::hasColumn('study_loads','enrollment_revision') && $before===$snapshot(),'Safe rollback changed original values.');
    $migration->up();
    repeatedCheck($before===$snapshot(),'Migration changed original values.');
    repeatedCheck(StudyLoad::where('enrollment_revision','!=',1)->count()===0,'Existing revision default was not one.');
    repeatedCheck(json_encode($originalTriggers)===json_encode($triggers()),'Migration changed original triggers.');
    repeatedCheck($plan->fresh()->title==='Enrollment migration private plan','Encrypted private records failed to decrypt.');
    $rejected=false;
    try { DB::table('study_loads')->where('id',$load->id)->update(['enrollment_revision'=>0]); } catch(Illuminate\Database\QueryException) { $rejected=true; }
    repeatedCheck($rejected && $load->fresh()->enrollment_revision===1,'Positive revision database constraint failed.');
    DB::table('study_loads')->where('id',$load->id)->update(['enrollment_revision'=>2]);$advanced=$snapshot(false);$rejected=false;
    try{$migration->down();}catch(RuntimeException){$rejected=true;}
    repeatedCheck($rejected && Schema::hasColumn('study_loads','enrollment_revision') && $advanced===$snapshot(false),'Unsafe rollback changed schema or data.');
    repeatedCheck($before===$snapshot(),'Revision update changed another original value.');
    if($fixture['driver']==='sqlite') {
        repeatedCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check==='ok','SQLite integrity failed.');
        repeatedCheck(DB::select('PRAGMA foreign_key_check')===[],'SQLite foreign keys failed.');
    }
    $result=['engine'=>$fixture['driver']==='sqlite' ? DB::selectOne('SELECT sqlite_version() AS version')->version : DB::selectOne('SELECT VERSION() AS version')->version,
        'original_tables_preserved'=>count($tables),'table_count_unchanged'=>true,'study_loads_defaulted_to_one'=>StudyLoad::count(),
        'identity_source_timestamps_items_classes_appointments_preserved'=>true,'encrypted_records_decrypt'=>true,'triggers_preserved'=>count($originalTriggers),
        'positive_revision_constraint'=>true,'safe_initial_rollback'=>true,'advanced_revision_rollback_refused'=>true,'fictional_only'=>true];
    repeatedWrite($directory.'/migration-result.json',$result);echo json_encode($result)."\n";
    if($fixture['driver']==='mysql')repeatedCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
} catch(Throwable $error) {
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException
        ? $error->getMessage() : 'Enrollment migration fixture check failed.'])."\n");exit(1);
}
