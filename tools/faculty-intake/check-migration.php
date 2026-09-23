<?php
declare(strict_types=1);

use App\Models\{ConsultationCase,ConsultationRequest,User};
use App\Services\ActionPlanService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Artisan,DB,Schema};

require __DIR__.'/bootstrap.php';
try {
    $fixture=facultyIntakeFixture($argv[1]??'', $argv[2]??null);
    facultyIntakeCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use an empty leased disposable fixture.');
    facultyIntakeCheck(Artisan::call('migrate',['--force'=>true])===0,'Fixture migration failed.');
    $migration=require $fixture['app_root'].'/database/migrations/2026_09_24_000090_add_consultation_origin.php';
    $migration->down();
    facultyIntakeCheck(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0,'Fixture seed failed.');
    $faculty=User::where('email','faculty@consulta.ai')->sole();$student=User::where('email','student@consulta.ai')->sole();
    $request=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();$case=$request->consultationCase;
    $plan=app(ActionPlanService::class)->createDraft($case,$faculty,['title'=>'Faculty-origin migration private title',
        'items'=>[['text'=>'Existing fictional encrypted task','due_on'=>App\Support\SchoolTime::today()->addDay()->toDateString()]]]);
    $tables=Schema::getTableListing(null,false);$columns=[];
    foreach($tables as $table)$columns[$table]=Schema::getColumnListing($table);
    $digest=function()use($columns):array{
        $result=[];foreach($columns as $table=>$selected){$rows=DB::table($table)->select($selected)->get()->map(fn($r)=>(array)$r)->all();
            usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));$result[$table]=hash('sha256',json_encode($rows));}ksort($result);return $result;};
    $triggers=fn()=>$fixture['driver']==='sqlite'?DB::select("SELECT name AS name, sql AS body FROM sqlite_master WHERE type='trigger' ORDER BY name")
        :DB::select('SELECT TRIGGER_NAME AS name,ACTION_STATEMENT AS body FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $before=$digest();$beforeTriggers=$triggers();
    $migration->up();facultyIntakeCheck($before===$digest(),'Origin migration changed original records.');
    facultyIntakeCheck(DB::table('consultation_requests')->whereNotNull('initiation_source')->orWhereNotNull('initiated_by')->count()===0,'Migration inferred a historical author.');
    $originalTriggers=array_values(array_filter($triggers(),fn($t)=>!str_starts_with($t->name,'consultation_origin_')));
    facultyIntakeCheck(json_encode($originalTriggers)===json_encode($beforeTriggers),'Origin migration changed existing guards.');
    $migration->down();facultyIntakeCheck($before===$digest() && !Schema::hasColumn('consultation_requests','initiation_source'),'Empty provenance rollback changed original data.');
    $migration->up();facultyIntakeCheck($before===$digest(),'Repeated add changed original records.');
    $rejected=false;try{$migration->up();}catch(RuntimeException){$rejected=true;}
    facultyIntakeCheck($rejected && $before===$digest(),'Duplicate up did not fail safely.');
    $raw=$request->getRawOriginal();unset($raw['id']);
    $make=function(array $extra)use($raw):int{$data=array_replace($raw,['request_number'=>'CR-FACULTY-ORIGIN-'.bin2hex(random_bytes(4))],$extra);return DB::table('consultation_requests')->insertGetId($data);};
    $blocked=function(callable $operation)use($fixture):void{
        $before=DB::table('consultation_requests')->orderBy('id')->get()->toJson();$rejected=false;
        try{$operation();}catch(QueryException $error){facultyIntakeCheck(in_array((int)($error->errorInfo[1]??0),$fixture['driver']==='sqlite'?[19]:[1644,1062],true),'Unexpected SQL error during guard test.');$rejected=true;}
        facultyIntakeCheck($rejected && $before===DB::table('consultation_requests')->orderBy('id')->get()->toJson(),'Origin guard accepted or partly committed a prohibited change.');
    };
    foreach([
        ['initiation_source'=>'student','initiated_by'=>$faculty->id],
        ['initiation_source'=>'faculty','initiated_by'=>$student->id],
        ['initiation_source'=>'Faculty','initiated_by'=>$faculty->id],
        ['initiation_source'=>'student','initiated_by'=>null],
        ['initiation_source'=>null,'initiated_by'=>$student->id],
        ['initiation_source'=>'other','initiated_by'=>$student->id],
    ] as $invalid)$blocked(fn()=>$make($invalid));
    $studentOrigin=$make(['initiation_source'=>'student','initiated_by'=>$student->id]);
    $facultyOrigin=$make(['initiation_source'=>'faculty','initiated_by'=>$faculty->id]);
    foreach([$studentOrigin,$facultyOrigin] as $id){
        $blocked(fn()=>DB::table('consultation_requests')->where('id',$id)->update(['initiation_source'=>null,'initiated_by'=>null]));
        $attrs=(array)DB::table('consultation_requests')->where('id',$id)->first();
        $blocked(fn()=>DB::statement('REPLACE INTO consultation_requests ('.implode(',',array_map(fn($key)=>'`'.$key.'`',array_keys($attrs))).') VALUES ('.implode(',',array_fill(0,count($attrs),'?')).')',array_values($attrs)));
    }
    $blocked(fn()=>DB::table('consultation_requests')->where('id',$request->id)->update(['initiation_source'=>'student','initiated_by'=>$student->id]));
    DB::table('consultation_requests')->where('id',$facultyOrigin)->update(['request_status'=>'faculty_review']);
    facultyIntakeCheck(DB::table('consultation_requests')->where('id',$facultyOrigin)->value('initiation_source')==='faculty','Ordinary request transition changed origin.');
    $rejected=false;try{$migration->down();}catch(RuntimeException){$rejected=true;}
    facultyIntakeCheck($rejected && Schema::hasColumn('consultation_requests','initiated_by'),'Origin history rollback was not refused.');
    facultyIntakeCheck($plan->fresh()->title==='Faculty-origin migration private title','Existing protected record cannot be decrypted.');
    if($fixture['driver']==='sqlite'){
        facultyIntakeCheck(DB::selectOne('PRAGMA integrity_check')->integrity_check==='ok','Integrity failed.');
        facultyIntakeCheck(DB::select('PRAGMA foreign_key_check')===[],'Foreign keys changed.');
    }
    $result=['passed'=>true,'driver'=>$fixture['driver'],'engine'=>$fixture['driver']==='sqlite'?DB::selectOne('SELECT sqlite_version() AS v')->v:DB::selectOne('SELECT VERSION() AS v')->v,
        'original_tables_preserved'=>count($tables),'original_triggers_preserved'=>count($beforeTriggers),'added_columns'=>2,'added_tables'=>0,
        'legacy_origins_unchanged_null'=>true,'encrypted_history_preserved'=>true,'insert_shape_immutable_origin_replace_guards'=>true,
        'safe_empty_rollback'=>true,'populated_rollback_refused'=>true,'fictional_only'=>true];
    facultyIntakeWrite($fixture['directory'].'/origin-migration-result.json',$result);echo json_encode($result).PHP_EOL;
    if($fixture['driver']==='mysql')facultyIntakeCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
}catch(Throwable $error){fwrite(STDERR,json_encode(['passed'=>false,'type'=>get_class($error),'check'=>$error instanceof RuntimeException&&!$error instanceof QueryException?$error->getMessage():'Origin migration probe failed.']).PHP_EOL);exit(1);}
