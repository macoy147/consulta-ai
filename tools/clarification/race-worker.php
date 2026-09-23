<?php
declare(strict_types=1);

use App\Http\Controllers\ProposalDemoController;
use App\Models\{ConsultationRequest, RequestClarification, User};
use App\Services\{CaseLifecycleService, ClarificationService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require __DIR__.'/bootstrap.php';
try {
    $fixture=clarificationFixture('mysql',$argv[1] ?? '');$jobPath=realpath($argv[2] ?? '');
    clarificationCheck($jobPath!==false && str_starts_with(str_replace('\\','/',$jobPath),$fixture['directory'].'/race-'),'Unsafe clarification race path.');
    $job=json_decode(file_get_contents($jobPath),true,512,JSON_THROW_ON_ERROR);$prefix=substr($jobPath,0,-5);
    $actor=User::findOrFail($job['actor_id']);$record=ConsultationRequest::findOrFail($job['request_id']);
    $round=isset($job['round_id'])?RequestClarification::findOrFail($job['round_id']):null;
    // Record lock timing, never body text or query bindings.
    DB::listen(function($query) use($prefix): void {
        file_put_contents($prefix.'.queries.jsonl',json_encode(['time'=>microtime(true),'sql'=>$query->sql,'milliseconds'=>$query->time],JSON_THROW_ON_ERROR).PHP_EOL,FILE_APPEND);
    });
    Auth::login($actor);
    $http=Request::create('/fixture/clarification','POST',$job['input']);
    $http->setLaravelSession(app('session')->driver());$http->setUserResolver(fn()=>$actor);app()->instance('request',$http);
    clarificationWrite($prefix.'.ready.json',['connection_id'=>(int)DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $deadline=microtime(true)+20;
    while(!is_file(dirname($jobPath).'/go')) { clarificationCheck(microtime(true)<$deadline,'Clarification race start timed out.');usleep(10000); }
    try {
        $service=app(ClarificationService::class);
        $saved=match($job['action']) {
            'ask'=>$service->ask($record,$actor,$job['input']),
            'reply'=>$service->reply($record,$round,$actor,$job['input']),
            'cancel'=>$service->cancel($record,$round,$actor,$job['input']),
            'accept'=>app(ProposalDemoController::class)->acceptSuggestion($http,$record),
            'reject'=>app(ProposalDemoController::class)->rejectRequest($http,$record),
            'status'=>app(CaseLifecycleService::class)->updateCase($record->consultationCase,$actor,$job['input']['status'],'Fictional race status reason.',0,0),
            default=>throw new RuntimeException('Unknown clarification race action.'),
        };
        $output=['outcome'=>'saved','action'=>$job['action']];
        if($saved instanceof RequestClarification)$output+=['round_id'=>$saved->id,'revision'=>$saved->revision,'status'=>$saved->status];
    }catch(ValidationException $error){$output=['outcome'=>'rejected','action'=>$job['action'],'status'=>422,'fields'=>array_keys($error->errors())];}
    catch(HttpException $error){$output=['outcome'=>'rejected','action'=>$job['action'],'status'=>$error->getStatusCode()];}
    clarificationWrite($prefix.'.result.json',$output);echo json_encode($output).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,json_encode(['outcome'=>'error','type'=>get_class($error),'driver_code'=>$error instanceof Illuminate\Database\QueryException?($error->errorInfo[1]??null):null]).PHP_EOL);exit(1);}
