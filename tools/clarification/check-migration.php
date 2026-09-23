<?php
declare(strict_types=1);

use App\Models\{CaseEvent, ConsultationCase, ConsultationRequest, RequestClarification, SystemNotification, User};
use App\Services\{ActionPlanService, ClarificationService, ConsultationRequestService};
use Illuminate\Support\Facades\{Artisan, Crypt, DB, Schema};

require __DIR__.'/bootstrap.php';
function checkClarification(bool $value, string $message): void { if (! $value) throw new RuntimeException($message); }
function rowsDigest(array $tables): array {
    $result=[];
    foreach($tables as $table) {
        $rows=DB::table($table)->get()->map(fn($row)=>(array)$row)->all();
        usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
        $result[$table]=['count'=>count($rows),'sha256'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];
    }
    ksort($result);return $result;
}
function blockedClarification(callable $operation, array $expectedCodes = [1644,1062]): void {
    if (DB::getDriverName() === 'sqlite') $expectedCodes = [19];
    $before=rowsDigest(['request_clarifications']);$blocked=false;
    try{$operation();}catch(Illuminate\Database\QueryException $e){
        checkClarification(in_array((int)($e->errorInfo[1]??0),$expectedCodes,true),'Guard check was a SQL/configuration error ('.(int)($e->errorInfo[1]??0).').');$blocked=true;
    }
    checkClarification($blocked && $before===rowsDigest(['request_clarifications']),'A protected mutation changed clarification history.');
}

try {
    $fixture = clarificationFixture($argv[1] ?? '', $argv[2] ?? null);
    $appRoot = $fixture['app_root'];
    checkClarification(!Schema::hasTable('users')||DB::table('users')->count()===0,'Use an empty leased disposable fixture.');
    checkClarification(Artisan::call('migrate',['--force'=>true])===0,'Fixture baseline migration failed.');
    $migration=require $appRoot.'/database/migrations/2026_09_24_000070_create_request_clarifications.php';
    checkClarification(RequestClarification::count() === 0, 'Fixture already contains clarification history.');
    $migration->down();
    checkClarification(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0,'Fictional seed failed.');
    $case=ConsultationCase::where('case_number','CASE-DEMO-001')->sole();
    $faculty=User::where('email','faculty@consulta.ai')->sole();$student=User::where('email','student@consulta.ai')->sole();
    $plan=app(ActionPlanService::class)->createDraft($case,$faculty,['title'=>'Clarification migration encrypted source',
        'items'=>[['text'=>'Existing fictional protected task','due_on'=>App\Support\SchoolTime::today()->addDay()->toDateString()]]]);
    $request=app(ConsultationRequestService::class)->submit($student,['concern_title'=>'General consultation',
        'concern_description'=>'I would like to arrange a fictional general consultation.', 'preferred_mode'=>'Either','privacy_acknowledgment'=>1]);
    $tables=Schema::getTableListing(null,false);$before=rowsDigest($tables);
    $triggerRows=fn()=>$fixture['driver']==='sqlite'
        ? DB::select("SELECT name AS TRIGGER_NAME, sql AS ACTION_STATEMENT FROM sqlite_master WHERE type='trigger' ORDER BY name")
        : DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
    $originalTriggers=$triggerRows();
    $snapshot=['tables'=>$before,'triggers'=>$originalTriggers,'engine'=>$fixture['driver']==='sqlite' ? DB::selectOne('SELECT sqlite_version() AS version')->version : DB::selectOne('SELECT VERSION() AS version')->version];
    file_put_contents($fixture['directory'].'/before-000070.json',json_encode($snapshot,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    $migration->up();
    checkClarification($before===rowsDigest($tables),'Additive migration changed original table values.');
    checkClarification(RequestClarification::count()===0,'Migration inferred questions.');
    checkClarification($plan->fresh()->title==='Clarification migration encrypted source','Existing encrypted data cannot be decrypted.');
    $newTriggers=$triggerRows();$newOriginal=array_values(array_filter($newTriggers,fn($t)=>!str_starts_with($t->TRIGGER_NAME,'clarification_')));
    checkClarification(json_encode($newOriginal)===json_encode($originalTriggers),'Original triggers changed.');
    $migration->down();checkClarification(!Schema::hasTable('request_clarifications')&&$before===rowsDigest($tables),'Empty rollback changed originals.');
    $migration->up();checkClarification($before===rowsDigest($tables),'Repeated additive migration changed originals.');

    // The service uses real encrypted content, audit, events and notifications; preserve parents and old encrypted data.
    $service=app(ClarificationService::class);$parentBefore=rowsDigest(['consultation_requests','consultation_cases','case_action_plans','case_action_plan_items']);
    $first=$service->ask($request,$faculty,['text'=>'Which fictional requirement needs explanation?', 'expected_clarification_id'=>0,'revision'=>0]);
    checkClarification(Crypt::decryptString(DB::table('request_clarifications')->where('id',$first->id)->value('question'))===$first->question,'Question encryption failed.');
    blockedClarification(fn()=>DB::table('request_clarifications')->where('id',$first->id)->update(['revision'=>0]));
    blockedClarification(fn()=>DB::table('request_clarifications')->where('id',$first->id)->update(['revision'=>-1]),[1644,1264]);
    blockedClarification(fn()=>DB::table('request_clarifications')->where('id',$first->id)->update(['question'=>Crypt::encryptString('Replacement question.') ]));
    blockedClarification(fn()=>DB::table('request_clarifications')->where('id',$first->id)->delete());
    $attrs=$first->getRawOriginal();unset($attrs['pending_request_id']);
    $replace=function(array $values){
        $columns=implode(',',array_map(fn($column)=>'`'.$column.'`',array_keys($values)));
        DB::statement('REPLACE INTO request_clarifications ('.$columns.') VALUES ('.implode(',',array_fill(0,count($values),'?')).')',array_values($values));
    };
    blockedClarification(fn()=>$replace($attrs));
    $withoutId=$attrs;unset($withoutId['id']);blockedClarification(fn()=>$replace($withoutId));
    blockedClarification(fn()=>RequestClarification::create(['consultation_request_id'=>$request->id,'asked_by'=>$faculty->id,
        'question'=>'Second pending question.','asked_at'=>now()]));
    $answered=$service->reply($request,$first,$student,['text'=>'The fictional diagram output needs explanation.','revision'=>1]);
    checkClarification($answered->status==='answered'&&$answered->revision===2&&Crypt::decryptString($answered->getRawOriginal('response'))===$answered->response,'Encrypted reply failed.');
    blockedClarification(fn()=>DB::table('request_clarifications')->where('id',$answered->id)->update(['response'=>Crypt::encryptString('Replacement answer.') ]));
    $second=$service->ask($request,$faculty,['text'=>'Please identify the fictional second task.', 'expected_clarification_id'=>$first->id,'revision'=>2]);
    $cancelled=$service->cancel($request,$second,$faculty,['reason'=>'The source already states the fictional requirement.','revision'=>1]);
    checkClarification($cancelled->status==='cancelled'&&$cancelled->revision===2&&Crypt::decryptString($cancelled->getRawOriginal('cancellation_reason'))===$cancelled->cancellation_reason,'Encrypted cancellation failed.');
    blockedClarification(fn()=>DB::table('request_clarifications')->where('id',$cancelled->id)->delete());
    $service->assertHead($request,$second->id,2,false);
    checkClarification($parentBefore===rowsDigest(['consultation_requests','consultation_cases','case_action_plans','case_action_plan_items']),'Exchange changed parent/history records.');
    $privateTokens=[$first->question,$answered->response,$second->question,$cancelled->cancellation_reason];
    foreach(['audit_logs','case_events','system_notifications'] as $table)foreach($privateTokens as $text)
        checkClarification(!str_contains(DB::table($table)->get()->toJson(),$text),'Private body leaked into generic effects.');
    $historyBefore=rowsDigest(['request_clarifications']);$refused=false;
    try{$migration->down();}catch(RuntimeException $e){$refused=true;}
    checkClarification($refused&&$historyBefore===rowsDigest(['request_clarifications']),'Historical rollback was not refused.');
    checkClarification($plan->fresh()->title==='Clarification migration encrypted source','Existing cipher changed during probes.');
    $result=['passed'=>true,'engine'=>$snapshot['engine'],'driver'=>$fixture['driver'],'original_tables_preserved'=>count($tables),
        'original_triggers_preserved'=>count($originalTriggers),'new_guards'=>count($newTriggers)-count($originalTriggers),
        'safe_empty_rollback'=>true,'history_rollback_refused'=>true,'encrypted_parent_and_exchange_records'=>true,
        'positive_revision'=>true,'one_pending_unique'=>true,'delete_replace_update_guards'=>true,
        'parent_status_and_records_unchanged'=>true,'generic_effects_no_private_body'=>true,'fictional_only'=>true];
    file_put_contents($fixture['directory'].'/migration-result.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($result).PHP_EOL;
    if ($fixture['driver'] === 'mysql') checkClarification(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
}catch(Throwable $e){
    // Never emit connection credentials or query bindings in a fixture failure.
    $safe=$e instanceof RuntimeException&&!$e instanceof Illuminate\Database\QueryException?$e->getMessage():'Native clarification probe failed.';
    fwrite(STDERR,json_encode(['passed'=>false,'class'=>get_class($e),'check'=>$safe,'driver_code'=>$e instanceof Illuminate\Database\QueryException?($e->errorInfo[1]??null):null]).PHP_EOL);exit(1);
}
