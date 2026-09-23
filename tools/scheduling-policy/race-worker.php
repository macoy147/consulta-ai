<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
try {
    $fixture=policyFixture('mysql',$argv[1]??'');
    $path=realpath($argv[2]??'');
    policyCheck($path!==false && str_starts_with(str_replace('\\','/',$path),$fixture['directory'].'/race-'),'Worker job outside guarded fixture.');
    $job=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);$stem=substr($path,0,-5);
    policyWrite($stem.'.ready.json',['connection_id'=>Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $until=microtime(true)+25;while(!is_file(dirname($path).'/go')){policyCheck(microtime(true)<$until,'Worker start timed out.');usleep(10000);}
    try {
        $actor=App\Models\User::withTrashed()->findOrFail($job['actor_id']);
        if($job['action']==='settings'){
            $saved=app(App\Services\SchedulingPolicyService::class)->save($actor,$job['input']);
            $result=['outcome'=>'saved','revision'=>$saved->revision];
        }elseif($job['action']==='propose'){
            $saved=app(App\Services\SmartSchedulingService::class)->propose(App\Models\ConsultationRequest::findOrFail($job['request_id']),
                $job['candidate_key'],$actor,null,$job['expected_revision'],$job['expected_head_id']);
            $result=['outcome'=>'saved','appointment_id'=>$saved->id];
        }else throw new RuntimeException('Unsupported worker action.');
    }catch(Illuminate\Validation\ValidationException $error){$result=['outcome'=>'rejected','kind'=>'validation','fields'=>array_keys($error->errors())];}
    catch(Symfony\Component\HttpKernel\Exception\HttpException $error){$result=['outcome'=>'rejected','kind'=>'http','status'=>$error->getStatusCode()];}
    policyWrite($stem.'.result.json',$result);
}catch(Throwable $error){fwrite(STDERR,'Policy race worker failed: '.$error->getMessage().PHP_EOL);exit(1);}
