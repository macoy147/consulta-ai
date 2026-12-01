<?php

require __DIR__.'/native-profile.php';

use App\Models\{AiTriageLog, AuditLog, ConsultationRequest, HitlRecord, User};
use App\Services\{AuditService, CaseLifecycleService, HitlReviewService, PriorityAiReviewService};
use Illuminate\Support\Facades\{Artisan, DB, Schema};

$report=['instance'=>$acceptanceIdentity,'database'=>$acceptanceSchema,'checks'=>[],'model_inference'=>false,'browser'=>false];
$output=$acceptanceDirectory.'/native-'.($acceptanceInitialize?'migrations-r2':'checks-r2-final').'.json';
function verifyNative(string $name, callable $action): void
{
    global $report,$output;
    $start=microtime(true);
    try { $detail=$action(); $result=['name'=>$name,'passed'=>true,'detail'=>$detail]; }
    catch (Throwable $error) { $result=['name'=>$name,'passed'=>false,'type'=>get_class($error),'code'=>$error->getCode(),'message'=>$error->getMessage()]; }
    $result['seconds']=round(microtime(true)-$start,3); $report['checks'][]=$result;
    file_put_contents($output,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo ($result['passed']?'PASS ':'FAIL ').$name."\n";
}
function ensureNative(bool $condition,string $message='Native acceptance assertion failed.'): void { if (!$condition) throw new RuntimeException($message); }
function expectNative(callable $action,int $status): void
{
    try { $action(); } catch (Illuminate\Validation\ValidationException $error) { ensureNative($status===422); return; }
    catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { ensureNative($error->getStatusCode()===$status); return; }
    throw new RuntimeException('Expected refusal '.$status.' was not returned.');
}
function snapshotNative(): array
{
    $snapshot=[];
    foreach (Schema::getTableListing(schemaQualified:false) as $table) if ($table!=='migrations') {
        $rows=DB::table($table)->get()->map(fn($row)=>(array)$row)->all();
        usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b))); $snapshot[$table]=$rows;
    }
    ksort($snapshot); return $snapshot;
}

if ($acceptanceInitialize) {
    verifyNative('populated native migrations 000120 and 000130 preserve original rows and triggers',function () use ($acceptanceRoot,$acceptanceDirectory) {
        $priority=database_path('migrations/2026_11_13_000120_add_frozen_priority_review_to_ai_assessments.php');
        $hitl=database_path('migrations/2026_12_01_000130_enforce_provisional_intake_and_record_hitl_decisions.php');
        $paths=array_values(array_diff(glob(database_path('migrations/*.php')),[$priority,$hitl]));
        ensureNative(Artisan::call('migrate',['--path'=>$paths,'--realpath'=>true,'--force'=>true])===0);
        ensureNative(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0);
        User::query()->update(['email_verified_at'=>now()]); // Fictional verified users in this new schema only.
        $request=ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
        $request->update(['reviewed_by'=>$request->assigned_faculty_id,'reviewed_at'=>now()]);
        $request->triageLog->update(['review_status'=>'modified','reviewed_by'=>$request->assigned_faculty_id,'reviewed_at'=>now(),'review_notes'=>'Fictional historical decision retained across native upgrades.']);
        $before=snapshotNative();
        ensureNative(Artisan::call('migrate',['--path'=>[$priority],'--realpath'=>true,'--force'=>true])===0);
        $after=snapshotNative();
        foreach ($after['ai_assessments'] as &$row) $row=array_diff_key($row,array_flip(['priority_ai_payload','priority_ai_review','priority_ai_revision','priority_ai_generated_at'])); unset($row);
        ensureNative($before===$after,'000120 changed existing values.');
        $request->fresh()->triageLog->update(['priority_ai_payload'=>acceptancePayload($request),'priority_ai_revision'=>1]);
        $before=snapshotNative();
        $triggers=DB::select('SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME');
        ensureNative(Artisan::call('migrate',['--path'=>[$hitl],'--realpath'=>true,'--force'=>true])===0);
        $after=snapshotNative(); unset($after['hitl_records']);
        ensureNative($before===$after,'000130 changed existing values.');
        foreach ($triggers as $trigger) ensureNative(DB::selectOne('SELECT ACTION_STATEMENT body FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?',[$trigger->TRIGGER_NAME])->body===$trigger->ACTION_STATEMENT);
        ensureNative(HitlRecord::count()===0);
        $columns=DB::select("SELECT TABLE_NAME,IS_NULLABLE,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME='priority' AND TABLE_NAME IN ('consultation_requests','consultation_cases')");
        foreach ($columns as $column) ensureNative($column->IS_NULLABLE==='YES' && $column->COLUMN_DEFAULT===null);
        file_put_contents($acceptanceDirectory.'/migration-preservation.json',json_encode(['tables_preserved'=>count($before),'triggers_preserved'=>count($triggers),'priority_columns'=>$columns],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        return ['tables_preserved'=>count($before),'triggers_preserved'=>count($triggers),'invented_history_rows'=>0];
    });
    $report['passed']=!in_array(false,array_column($report['checks'],'passed'),true);
    file_put_contents($output,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    exit($report['passed']?0:1);
}

$run=strtoupper(bin2hex(random_bytes(3)));
$lifecycle=app(CaseLifecycleService::class); $hitl=app(HitlReviewService::class); $priority=app(PriorityAiReviewService::class);

verifyNative('provisional native values and formal progression/referral gates',function () use ($run,$lifecycle,$hitl) {
    $request=acceptanceRequest($run.'-GATES');
    ensureNative($request->priority===null && $request->consultationCase->priority===null && $request->validatedPriority()===null);
    foreach (['in_progress','resolved','closed'] as $status) expectNative(fn()=>$lifecycle->updateCase($request->consultationCase,$request->faculty,$status,'Fictional pending case.',0,0),422);
    expectNative(fn()=>$hitl->assertComplete($request,'referral'),422);
    return ['refused_formal_states'=>3,'ordinary_referral_refused'=>true];
});

verifyNative('native explicit priority decisions do not bypass category and route review',function () use ($run,$priority,$lifecycle) {
    $request=acceptanceRequest($run.'-REVIEW'); acceptanceSuggestion($request);
    $original=$request->fresh()->triageLog->getRawOriginal('priority_ai_payload');
    $priority->review($request->fresh(),$request->faculty,acceptanceReview($request));
    $fresh=$request->fresh();
    ensureNative($fresh->priority==='High' && $fresh->consultationCase->priority==='High' && $fresh->reviewed_at===null);
    ensureNative($fresh->triageLog->priority_ai_review['reviewed_by']===$fresh->assigned_faculty_id);
    ensureNative($fresh->triageLog->getRawOriginal('priority_ai_payload')===$original);
    expectNative(fn()=>$priority->review($fresh,$fresh->faculty,acceptanceReview($fresh)),409);
    expectNative(fn()=>$lifecycle->updateCase($fresh->consultationCase,$fresh->faculty,'closed','Still requires category and route review.',0,0),422);
    return ['priority'=>'High','initial_review_still_pending'=>true,'duplicate_refused'=>true];
});

verifyNative('native review refuses other roles, stale revision and stale concern hash',function () use ($run,$priority) {
    $request=acceptanceRequest($run.'-AUTH'); acceptanceSuggestion($request);
    foreach (['student','faculty2','dean','guidance','admin'] as $email) expectNative(fn()=>$priority->review($request->fresh(),User::where('email',$email.'@consulta.ai')->firstOrFail(),acceptanceReview($request)),403);
    expectNative(fn()=>$priority->review($request->fresh(),$request->faculty,array_replace(acceptanceReview($request),['revision'=>2])),409);
    expectNative(fn()=>$priority->review($request->fresh(),$request->faculty,array_replace(acceptanceReview($request),['input_sha256'=>str_repeat('0',64)])),409);
    ensureNative($request->fresh()->triageLog->priority_ai_review===null);
    return ['unauthorized_roles_refused'=>5,'stale_refusals'=>2];
});

verifyNative('native append-only history guards reject UPDATE DELETE REPLACE and duplicate-key writes',function () {
    $raw=(array)DB::table('hitl_records')->first(); ensureNative((bool)$raw);
    $sql='INSERT INTO hitl_records (id,consultation_request_id,actor_user_id,kind,input_sha256,payload,created_at) VALUES (?,?,?,?,?,?,?)';
    $values=array_map(fn($field)=>$raw[$field],['id','consultation_request_id','actor_user_id','kind','input_sha256','payload','created_at']);
    $attempts=[fn()=>DB::table('hitl_records')->where('id',$raw['id'])->update(['kind'=>'tampered']),fn()=>DB::table('hitl_records')->where('id',$raw['id'])->delete(),
        fn()=>DB::statement(str_replace('INSERT INTO','REPLACE INTO',$sql),$values),fn()=>DB::statement($sql.' ON DUPLICATE KEY UPDATE kind=VALUES(kind)',$values),fn()=>DB::statement(str_replace('INSERT INTO','INSERT IGNORE INTO',$sql),$values)];
    foreach ($attempts as $attempt) {
        try { $attempt(); throw new RuntimeException('A history mutation was permitted.'); }
        catch (Illuminate\Database\QueryException $error) { ensureNative(($error->errorInfo[0]??null)==='45000','Unexpected SQL failure, not the history guard.'); }
        ensureNative((array)DB::table('hitl_records')->where('id',$raw['id'])->first()===$raw);
    }
    try { DB::statement('TRUNCATE TABLE hitl_records'); throw new RuntimeException('DML-only fixture user unexpectedly has DDL authority.'); }
    catch (Illuminate\Database\QueryException $error) { ensureNative(($error->errorInfo[1]??null)===1142); }
    return ['guarded_mutations'=>count($attempts),'app_ddl_denied'=>true];
});

verifyNative('native audit failure rolls back priority review and immutable history atomically',function () use ($run,$priority) {
    $request=acceptanceRequest($run.'-ROLLBACK'); acceptanceSuggestion($request);
    $before=snapshotNative(); $audit=app(AuditService::class);
    app()->instance(AuditService::class,new class extends AuditService {
        public function log(string $action,?User $actor=null,?Illuminate\Database\Eloquent\Model $subject=null,array $facts=[]): AuditLog { throw new RuntimeException('Fictional native audit outage'); }
    });
    try { $priority->review($request->fresh(),$request->faculty,acceptanceReview($request)); throw new LogicException('Audit failure did not abort.'); }
    catch (RuntimeException $error) { ensureNative($error->getMessage()==='Fictional native audit outage'); }
    finally { app()->instance(AuditService::class,$audit); }
    ensureNative(snapshotNative()===$before,'Partial native review writes survived rollback.');
    return ['all_table_rows_unchanged'=>true,'transaction_depth'=>DB::transactionLevel()];
});

verifyNative('000130 refuses destructive automatic rollback on native MySQL',function () {
    $before=snapshotNative();
    try { (require database_path('migrations/2026_12_01_000130_enforce_provisional_intake_and_record_hitl_decisions.php'))->down(); throw new LogicException('Destructive rollback allowed.'); }
    catch (RuntimeException $error) { ensureNative(str_contains($error->getMessage(),'forward migration')); }
    ensureNative($before===snapshotNative()); return ['retained_rows'=>true];
});

function nativeWorker(string $name,ConsultationRequest $request): array
{
    global $acceptanceDirectory;
    $pipes=[];
    $process=proc_open([PHP_BINARY,__DIR__.'/native-worker.php',$name,(string)$request->id],[0=>['pipe','r'],1=>['file',$acceptanceDirectory.'/workers/'.$name.'.stdout','w'],2=>['file',$acceptanceDirectory.'/workers/'.$name.'.stderr','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Native worker could not start.');
    fclose($pipes[0]); return ['process'=>$process,'name'=>$name];
}
function nativeWaiters(array $workers): int
{
    global $acceptanceDirectory,$acceptanceAdmin;
    $deadline=microtime(true)+12;
    do {
        $ready=true;
        foreach ($workers as $worker) if (!is_file($acceptanceDirectory.'/workers/'.$worker['name'].'.ready')) $ready=false;
        if ($ready) {
            $count=(int)$acceptanceAdmin->query('SELECT COUNT(*) FROM performance_schema.data_lock_waits')->fetchColumn();
            if ($count>=count($workers)) {
                $locks=$acceptanceAdmin->query('SELECT l.OBJECT_SCHEMA,l.OBJECT_NAME,l.LOCK_TYPE,l.LOCK_MODE,l.LOCK_STATUS FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID AND l.ENGINE=w.ENGINE')->fetchAll(PDO::FETCH_ASSOC);
                file_put_contents($acceptanceDirectory.'/workers/'.$workers[0]['name'].'.lock-waits.json',json_encode($locks,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
                return $count;
            }
        }
        usleep(50000);
    } while (microtime(true)<$deadline);
    throw new RuntimeException('Expected real InnoDB lock wait was not observed.');
}
function nativeFinish(array $workers): array
{
    global $acceptanceDirectory;
    $results=[];
    foreach ($workers as $worker) {
        ensureNative(proc_close($worker['process'])===0,'Native child failed.');
        $results[]=json_decode(file_get_contents($acceptanceDirectory.'/workers/'.$worker['name'].'.json'),true,flags:JSON_THROW_ON_ERROR);
    }
    return $results;
}

verifyNative('real competing reviews serialize on participant locks and commit exactly one decision',function () use ($run) {
    $request=acceptanceRequest($run.'-RACE'); acceptanceSuggestion($request);
    DB::beginTransaction();
    try {
        User::whereIn('id',[$request->student_id,$request->assigned_faculty_id])->orderBy('id')->lockForUpdate()->get();
        $workers=[nativeWorker(strtolower($run).'-race-a',$request),nativeWorker(strtolower($run).'-race-b',$request)];
        $waiters=nativeWaiters($workers); DB::commit();
    } catch (Throwable $error) { DB::rollBack(); throw $error; }
    $results=nativeFinish($workers); $statuses=array_column($results,'status'); sort($statuses);
    ensureNative($statuses===[200,409]);
    ensureNative(HitlRecord::where('consultation_request_id',$request->id)->where('kind','priority_review')->count()===1);
    ensureNative($request->fresh()->priority==='High' && $request->fresh()->consultationCase->priority==='High');
    return ['observed_lock_waits'=>$waiters,'workers'=>$results,'committed_decisions'=>1];
});

verifyNative('authority revoked while review waits is rechecked after the native lock',function () use ($run) {
    $request=acceptanceRequest($run.'-REVOKED'); acceptanceSuggestion($request);
    DB::beginTransaction();
    try {
        User::whereKey($request->assigned_faculty_id)->lockForUpdate()->firstOrFail()->update(['account_status'=>'inactive']);
        $workers=[nativeWorker(strtolower($run).'-revoked',$request)];
        $waiters=nativeWaiters($workers); DB::commit();
    } catch (Throwable $error) { DB::rollBack(); throw $error; }
    try {
        $results=nativeFinish($workers); ensureNative($results[0]['status']===403);
        ensureNative($request->fresh()->priority===null && $request->fresh()->triageLog->priority_ai_review===null);
        ensureNative(HitlRecord::where('consultation_request_id',$request->id)->count()===0);
    } finally { User::whereKey($request->assigned_faculty_id)->update(['account_status'=>'active']); }
    return ['observed_lock_waits'=>$waiters,'workers'=>$results,'partial_decisions'=>0];
});

verifyNative('native safety disposition remains scoped, authorized and never unlocks ordinary closure',function () use ($run,$lifecycle,$hitl) {
    $request=acceptanceRequest($run.'-SAFETY');
    $input=['safety_exception'=>true,'safety_reason'=>'Fictional immediate support requires an authorized handoff.','safety_procedure'=>'Fictional institutional procedure S-1','assessment_revision'=>$hitl->revision($request,$request->consultationCase)];
    $target=User::where('email','guidance@consulta.ai')->firstOrFail();
    $action=['referral_number'=>'RF-NATIVE-'.$run,'target_user_id'=>$target->id,'target_role'=>$target->role];
    expectNative(fn()=>$lifecycle->withLockedCase($request->consultationCase,fn($record,$case)=>$hitl->safetyDisposition($record,$case,User::where('email','faculty2@consulta.ai')->firstOrFail(),$input,$action)),403);
    expectNative(fn()=>$lifecycle->withLockedCase($request->consultationCase,fn($record,$case)=>$hitl->safetyDisposition($record,$case,$record->faculty,array_diff_key($input,['safety_reason'=>1]),$action)),422);
    $history=$lifecycle->withLockedCase($request->consultationCase,fn($record,$case)=>$hitl->safetyDisposition($record,$case,$record->faculty,$input,$action));
    ensureNative($history->payload['category_priority_approved']===false && $request->fresh()->validatedPriority()===null);
    expectNative(fn()=>$lifecycle->updateCase($request->consultationCase,$request->faculty,'closed','Pending despite safety disposition.',0,0),422);
    return ['safety_history_id'=>$history->id,'ordinary_closure_refused'=>true];
});

verifyNative('000120 direct down succeeds but removes AI fields in a separate rollback schema',function () use ($run,$acceptanceSchema,$acceptanceAdmin) {
    $schema=$acceptanceSchema.'_down_'.strtolower($run);
    $acceptanceAdmin->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    config(['database.connections.acceptance_ddl'=>array_replace(config('database.connections.mysql'),['database'=>$schema,'username'=>'root','password'=>''])]);
    $original=DB::getDefaultConnection(); DB::setDefaultConnection('acceptance_ddl');
    try {
        Schema::create('ai_assessments',function ($table) { $table->id(); $table->string('suggested_priority'); });
        DB::table('ai_assessments')->insert(['id'=>1,'suggested_priority'=>'Normal']);
        $migration=require database_path('migrations/2026_11_13_000120_add_frozen_priority_review_to_ai_assessments.php');
        $migration->up();
        DB::table('ai_assessments')->where('id',1)->update(['priority_ai_payload'=>'Disposable rollback evidence','priority_ai_review'=>'Disposable rollback decision']);
        $migration->down();
        ensureNative(!Schema::hasColumn('ai_assessments','priority_ai_payload') && !Schema::hasColumn('ai_assessments','priority_ai_review'));
        ensureNative((array)DB::table('ai_assessments')->first()===['id'=>1,'suggested_priority'=>'Normal']);
        return ['schema'=>$schema,'original_fields_preserved'=>true,'ai_evidence_and_review_columns_removed'=>true,'safe_for_populated_rollout'=>false];
    } finally { DB::setDefaultConnection($original); DB::purge('acceptance_ddl'); }
});

verifyNative('failed 000130 native DDL leaves partial changes and requires forward recovery',function () use ($run,$acceptanceSchema,$acceptanceAdmin) {
    $schema=$acceptanceSchema.'_failure_'.strtolower($run);
    $acceptanceAdmin->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    config(['database.connections.acceptance_ddl'=>array_replace(config('database.connections.mysql'),['database'=>$schema,'username'=>'root','password'=>''])]);
    $original=DB::getDefaultConnection(); DB::setDefaultConnection('acceptance_ddl');
    try {
        foreach (['consultation_requests','consultation_cases'] as $name) Schema::create($name,function ($table) { $table->id(); $table->string('priority',20)->default('Normal'); });
        Schema::create('hitl_records',fn($table)=>$table->id()); // Deliberate native DDL name collision.
        DB::table('consultation_requests')->insert(['id'=>1,'priority'=>'High']);
        $pdo=DB::connection()->getPdo(); $pdo->beginTransaction();
        try { (require database_path('migrations/2026_12_01_000130_enforce_provisional_intake_and_record_hitl_decisions.php'))->up(); throw new LogicException('Expected native DDL failure.'); }
        catch (Illuminate\Database\QueryException $error) { ensureNative(($error->errorInfo[1]??null)===1050); }
        ensureNative(!$pdo->inTransaction(),'Native DDL unexpectedly retained the transaction.');
        $column=DB::selectOne("SELECT IS_NULLABLE nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='consultation_requests' AND COLUMN_NAME='priority'");
        ensureNative($column->nullable==='YES' && DB::table('consultation_requests')->value('priority')==='High');
        return ['schema'=>$schema,'ddl_changes_survived_failed_migration'=>true,'historical_row_preserved'=>true,'automatic_recovery_verified'=>false];
    } finally { DB::setDefaultConnection($original); DB::purge('acceptance_ddl'); }
});

$report['passed']=!in_array(false,array_column($report['checks'],'passed'),true);
file_put_contents($output,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
exit($report['passed']?0:1);
