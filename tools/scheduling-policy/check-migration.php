<?php
declare(strict_types=1);

use App\Models\{ConsultationRequest, User};
use App\Services\{ActionPlanService, SchedulingPolicyService};
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Artisan, DB, Schema};

require __DIR__.'/bootstrap.php';
try {
    $fixture=policyFixture($argv[1]??'', $argv[2]??null);
    policyCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use the empty leased disposable fixture.');
    policyActiveBaseline($fixture);
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_24_000100_create_scheduling_policies_table.php';
    $migration->down();
    policyCheck(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0,'Cannot seed fictional fixture.');
    $faculty=User::where('email','faculty@consulta.ai')->sole();$admin=User::where('role','admin')->sole();
    $case=ConsultationRequest::where('request_number','CR-DEMO-001')->sole()->consultationCase;
    $plan=app(ActionPlanService::class)->createDraft($case,$faculty,['title'=>'Policy migration encrypted fixture',
        'items'=>[['text'=>'Preserved fictional task','due_on'=>App\Support\SchoolTime::today()->addDay()->toDateString()]]]);
    $tables=Schema::getTableListing(null,false);$columns=[];foreach($tables as $table)$columns[$table]=Schema::getColumnListing($table);
    $digest=function()use($columns):array{
        $out=[];foreach($columns as $table=>$fields){$rows=DB::table($table)->select($fields)->get()->map(fn($row)=>(array)$row)->all();
            usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));$out[$table]=hash('sha256',json_encode($rows));}
        ksort($out);return $out;
    };
    $triggers=fn()=>$fixture['driver']==='sqlite'?DB::select("SELECT name,sql AS body FROM sqlite_master WHERE type='trigger' ORDER BY name")
        :DB::select('SELECT TRIGGER_NAME AS name,ACTION_STATEMENT AS body FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $before=$digest();$beforeTriggers=$triggers();
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_24_000100_create_scheduling_policies_table.php';
    $migration->up();policyCheck($before===$digest(),'Policy migration changed original records.');
    policyCheck(json_encode($beforeTriggers)===json_encode($triggers()),'Policy migration changed original triggers.');
    policyCheck(count(Schema::getTableListing(null,false))===count($tables)+1,'Policy must add exactly one table.');
    $service=app(SchedulingPolicyService::class);policyCheck($service->current()->revision===1,'Initial policy revision differs.');
    $migration->down();policyCheck(!Schema::hasTable('scheduling_policies') && $before===$digest(),'Pristine policy rollback changed original records.');
    $migration->up();$rejected=false;try{$migration->up();}catch(RuntimeException){$rejected=true;}
    policyCheck($rejected && $before===$digest(),'Duplicate migration did not fail safely.');
    $constraints=0;
    foreach([['id'=>2],['revision'=>0],['revision'=>4294967296],['allowed_weekday_mask'=>0],['allowed_weekday_mask'=>128],
        ['availability_preview_days'=>0],['appointment_suggestion_days'=>91],['default_slot_duration_minutes'=>17],
        ['appointment_reminder_hours'=>169],['updated_by'=>999999]] as $invalid){
        $old=DB::table('scheduling_policies')->get()->toJson();$blocked=false;
        try{DB::table('scheduling_policies')->where('id',1)->update($invalid);}catch(QueryException $error){
            policyCheck(in_array((int)($error->errorInfo[1]??0),$fixture['driver']==='sqlite'?[19]:[3819,4025,1264,1216,1452],true),'Unexpected native constraint error.');$blocked=true;
        }
        policyCheck($blocked && $old===DB::table('scheduling_policies')->get()->toJson(),'Invalid persisted policy was accepted.');$constraints++;
    }
    $data=['revision'=>1,'availability_preview_days'=>7,'appointment_suggestion_days'=>14,'default_slot_duration_minutes'=>45,
        'appointment_reminder_hours'=>2,'allowed_weekdays'=>['Monday','Wednesday']];
    $service->save($admin,$data);$rejected=false;try{$migration->down();}catch(RuntimeException){$rejected=true;}
    policyCheck($rejected && Schema::hasTable('scheduling_policies'),'Changed policy history rollback was allowed.');
    $policyBefore=DB::table('scheduling_policies')->get()->toJson();$auditBefore=DB::table('audit_logs')->orderBy('id')->get()->toJson();
    $fault=$fixture['driver']==='sqlite'
        ?"CREATE TRIGGER fail_policy_audit BEFORE INSERT ON audit_logs WHEN NEW.action='scheduling.policy_updated' BEGIN SELECT RAISE(ABORT,'policy audit fixture'); END"
        :"CREATE TRIGGER fail_policy_audit BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='scheduling.policy_updated' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='policy audit fixture'; END IF; END";
    DB::unprepared($fault);$blocked=false;
    try{$service->save($admin,array_replace($data,['revision'=>2,'appointment_reminder_hours'=>3]));}catch(QueryException $error){
        policyCheck((int)($error->errorInfo[1]??0)===($fixture['driver']==='sqlite'?19:1644),'Unexpected audit failure code.');
        policyCheck(str_contains($error->getMessage(),'policy audit fixture'),'Expected actual audit trigger failure.');$blocked=true;
    } finally {DB::unprepared('DROP TRIGGER fail_policy_audit');}
    policyCheck($blocked && $policyBefore===DB::table('scheduling_policies')->get()->toJson() && $auditBefore===DB::table('audit_logs')->orderBy('id')->get()->toJson(),'Audit failure left partial settings.');
    policyCheck($plan->fresh()->title==='Policy migration encrypted fixture','Existing encrypted record unreadable.');
    if($fixture['driver']==='sqlite')policyCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check==='ok' && DB::select('PRAGMA foreign_key_check')===[],'SQLite integrity failed.');
    $result=['passed'=>true,'driver'=>$fixture['driver'],'original_tables'=>count($tables),'added_tables'=>1,
        'preserved_original_values'=>true,'preserved_triggers'=>count($beforeTriggers),'constraints_rejected'=>$constraints,
        'pristine_down'=>true,'changed_history_down_blocked'=>true,'actual_audit_trigger_rollback'=>true,'encrypted_records_preserved'=>true];
    if($fixture['driver']==='mysql'){policyActiveBaseline($fixture);$result['cleanup_users']=DB::table('users')->count();$result['cleanup_tables']=count(Schema::getTableListing(null,false));}
    policyWrite($fixture['directory'].'/migration-result.json',$result);echo json_encode($result).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,'Policy migration check failed: '.$error->getMessage().PHP_EOL);exit(1);}
