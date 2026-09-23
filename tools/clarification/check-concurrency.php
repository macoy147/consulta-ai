<?php
declare(strict_types=1);

use App\Models\{AuditLog, ConsultationRequest, RequestClarification, User};
use App\Services\{ClarificationService, ConsultationRequestService, IntakeEligibilityService};
use Illuminate\Support\Facades\{Artisan, DB, Schema};
use Symfony\Component\Process\Process;

require __DIR__.'/bootstrap.php';
$processes=[];
try {
    $manifest=$argv[1] ?? '';$fixture=clarificationFixture('mysql',$manifest);
    clarificationCheck(!Schema::hasTable('users') || DB::table('users')->count()===0,'Use an empty leased disposable native fixture.');
    clarificationCheck(Artisan::call('migrate',['--force'=>true])===0,'Disposable migration failed.');
    clarificationCheck(Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true])===0,'Fictional seed failed.');
    $student=User::where('email','student@consulta.ai')->sole();$faculty=User::where('email','faculty@consulta.ai')->sole();
    $service=app(ClarificationService::class);$lockUserId=min($student->id,$faculty->id);
    $newRequest=function() use($student,$faculty): ConsultationRequest {
        $record=app(ConsultationRequestService::class)->submit($student,['concern_title'=>'Fictional general consultation',
            'concern_description'=>'I would like a general consultation about my academic work.','preferred_mode'=>'Either','privacy_acknowledgment'=>1]);
        clarificationCheck($record->assigned_faculty_id===$faculty->id && $record->request_type==='general','Unexpected fixture request branch.');return $record;
    };
    $job=fn(string $action,ConsultationRequest $record,array $input=[],?RequestClarification $round=null)=>[
        'action'=>$action,'request_id'=>$record->id,'actor_id'=>$action==='reply'?$student->id:$faculty->id,
        'input'=>$input,'round_id'=>$round?->id];
    $askInput=['text'=>'Which fictional output needs more explanation?','expected_clarification_id'=>0,'revision'=>0];
    $answerInput=['text'=>'I need help with the fictional diagram output.','revision'=>1];
    $cancelInput=['reason'=>'The original concern contains the fictional details.','revision'=>1];
    $snapshot=function(): array {
        $result=[];foreach(['request_clarifications','consultation_requests','consultation_cases','ai_assessments','case_events','audit_logs','system_notifications'] as $table)
            $result[$table]=hash('sha256',DB::table($table)->orderBy('id')->get()->toJson());return $result;
    };
    $changeAccount=function(User $user,array $changes): void {
        DB::transaction(function() use($user,$changes): void {
            $current=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(IntakeEligibilityService::class)->mutate($current,$changes,function() use($current,$changes){$current->update($changes);return $current;});
        });
    };
    $race=function(string $name,array $jobs,?callable $beforeUnlock=null,array $expected=['rejected','saved']) use($fixture,$manifest,$lockUserId,&$processes): array {
        $directory=$fixture['directory'].'/race-'.$name.'-'.bin2hex(random_bytes(4));mkdir($directory,0700,true);$processes=[];
        foreach($jobs as $index=>$job) {
            $path=$directory.'/worker-'.$index.'.json';clarificationWrite($path,$job);
            $process=new Process([PHP_BINARY,__DIR__.'/race-worker.php',$manifest,$path],$fixture['app_root']);$process->setTimeout(40);$process->start();$processes[]=$process;
        }
        $wait=function(callable $ready,string $message) use(&$processes): void {
            $deadline=microtime(true)+18;while(!$ready()) {
                foreach($processes as $process)clarificationCheck($process->isRunning(),'Clarification worker exited early: '.$process->getErrorOutput());
                clarificationCheck(microtime(true)<$deadline,$message);usleep(10000);
            }
        };
        $wait(fn()=>is_file($directory.'/worker-0.ready.json') && is_file($directory.'/worker-1.ready.json'),'Clarification workers did not start.');
        $connections=[];foreach([0,1] as $index)$connections[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.ready.json'),true)['connection_id'];
        clarificationCheck($connections[0]!==$connections[1],'Independent native connections are required.');
        DB::beginTransaction();DB::table('users')->where('id',$lockUserId)->lockForUpdate()->first();touch($directory.'/go');
        $wait(function() use($connections): bool {
            $queries=DB::select('SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections);
            return count(array_filter($queries,fn($row)=>str_contains(strtolower((string)$row->INFO),'for update') && str_contains(strtolower((string)$row->INFO),'users')))===2;
        },'Both writers were not observed at actual participant locks.');
        clarificationWrite($directory.'/barrier.json',['holding_user_id'=>$lockUserId,
            'processes'=>DB::select('SELECT ID,INFO,STATE FROM information_schema.PROCESSLIST WHERE ID IN (?,?)',$connections)]);
        if($beforeUnlock)$beforeUnlock();DB::commit();$results=[];
        foreach($processes as $index=>$process) {
            clarificationCheck($process->wait()===0,'Clarification worker failed: '.$process->getErrorOutput());
            $results[]=json_decode(file_get_contents($directory.'/worker-'.$index.'.result.json'),true,512,JSON_THROW_ON_ERROR);
        }
        $processes=[];$outcomes=array_column($results,'outcome');sort($outcomes);
        $result=['independent_connections'=>2,'both_writers_observed_at_participant_lock'=>true,'outcomes'=>$results];clarificationWrite($directory.'/result.json',$result);
        clarificationCheck($outcomes===$expected,'Unexpected outcomes for '.$name.': '.json_encode($outcomes));return $result;
    };
    $results=[];$record=$newRequest();$auditBefore=AuditLog::count();
    $results['duplicate_ask']=$race('duplicate-ask',[$job('ask',$record,$askInput),$job('ask',$record,$askInput)]);
    clarificationCheck(RequestClarification::where('consultation_request_id',$record->id)->count()===1 && AuditLog::count()===$auditBefore+1,'Duplicate question created extra history or audit.');

    $record=$newRequest();$auditBefore=AuditLog::count();
    $results['ask_versus_review']=$race('ask-versus-review',[$job('ask',$record,$askInput),$job('accept',$record,['clarification_id'=>0,'clarification_revision'=>0])]);
    $question=RequestClarification::where('consultation_request_id',$record->id)->first();$reviewed=$record->fresh()->reviewed_at!==null;
    clarificationCheck(($question!==null)!==$reviewed && AuditLog::count()===$auditBefore+1,'Question and review both committed or produced extra audit.');

    $record=$newRequest();$round=$service->ask($record,$faculty,$askInput);$parentBefore=$record->fresh()->getRawOriginal();$auditBefore=AuditLog::count();
    $results['reply_versus_cancel']=$race('reply-versus-cancel',[$job('reply',$record,$answerInput,$round),$job('cancel',$record,$cancelInput,$round)]);
    $round=$round->fresh();clarificationCheck(in_array($round->status,['answered','cancelled'],true) && $round->revision===2 && AuditLog::count()===$auditBefore+1
        && $parentBefore===$record->fresh()->getRawOriginal(),'Concurrent terminal transition changed parent or history twice.');

    $record=$newRequest();$before=$snapshot();
    $results['faculty_deactivated_before_ask']=$race('faculty-deactivated',[$job('ask',$record,$askInput),$job('ask',$record,$askInput)],
        fn()=>$changeAccount($faculty,['account_status'=>'inactive']),['rejected','rejected']);
    clarificationCheck($before===$snapshot(),'Unavailable author left partial clarification effects.');$changeAccount($faculty,['account_status'=>'active']);

    $record=$newRequest();$round=$service->ask($record,$faculty,$askInput);$before=$snapshot();
    $results['student_role_changed_before_reply']=$race('student-role-changed',[$job('reply',$record,$answerInput,$round),$job('reply',$record,$answerInput,$round)],
        fn()=>$changeAccount($student,['role'=>User::ROLE_FACULTY]),['rejected','rejected']);
    clarificationCheck($before===$snapshot(),'Changed student role left partial clarification effects.');$changeAccount($student,['role'=>User::ROLE_STUDENT]);

    $record=$newRequest();$round=$service->ask($record,$faculty,$askInput);$before=$snapshot();
    $results['pending_blocks_closure']=$race('pending-closure',[$job('status',$record,['status'=>'closed']),$job('status',$record,['status'=>'in_progress'])],null,['rejected','rejected']);
    clarificationCheck($before===$snapshot(),'Generic case status bypassed the pending gate.');

    $record=$newRequest();$round=$service->ask($record,$faculty,$askInput);$afterReply=null;
    $stale=['clarification_id'=>$round->id,'clarification_revision'=>1];
    $results['completed_reply_invalidates_review_and_rejection']=$race('stale-after-answer',[$job('accept',$record,$stale),$job('reject',$record,$stale+['reason'=>'Fictional stale rejection.'])],
        function() use($service,$record,$round,$student,$answerInput,$snapshot,&$afterReply): void {
            $service->reply($record,$round,$student,$answerInput);$afterReply=$snapshot();
        },['rejected','rejected']);
    clarificationCheck($afterReply===$snapshot() && $record->fresh()->request_status==='submitted','Stale review/rejection changed records after the answer.');

    $record=$newRequest();$before=$snapshot();
    $results['faculty_deactivated_before_review']=$race('review-deactivated',[$job('accept',$record,['clarification_id'=>0,'clarification_revision'=>0]),$job('reject',$record,['clarification_id'=>0,'clarification_revision'=>0,'reason'=>'Fictional unavailable reviewer.'])],
        fn()=>$changeAccount($faculty,['account_status'=>'inactive']),['rejected','rejected']);
    clarificationCheck($before===$snapshot(),'Unavailable reviewer left partial review effects.');

    $result=['passed'=>true,'engine'=>DB::selectOne('SELECT VERSION() AS version')->version,'races'=>$results,
        'one_terminal_transition_per_round'=>true,'no_partial_rejected_writes'=>true,'fictional_only'=>true];
    clarificationWrite($fixture['directory'].'/concurrency-result.json',$result);echo json_encode(['passed'=>true,'engine'=>$result['engine'],'races'=>count($results)]).PHP_EOL;
    clarificationCheck(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable cleanup failed.');
}catch(Throwable $error) {
    if(class_exists(DB::class))while(DB::transactionLevel()>0)DB::rollBack();foreach($processes as $process)if($process->isRunning())$process->stop(1);
    fwrite(STDERR,json_encode(['passed'=>false,'error_type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException
        ?$error->getMessage():'Clarification concurrency fixture check failed.','driver_code'=>$error instanceof Illuminate\Database\QueryException?($error->errorInfo[1]??null):null]).PHP_EOL);exit(1);
}
