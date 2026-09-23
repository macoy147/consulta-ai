<?php
declare(strict_types=1);
use App\Models\User;
use App\Services\{FacultyConsultationRequestService,ConsultationRequestService};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
require __DIR__.'/bootstrap.php';
try{
    $fixture=facultyIntakeFixture('mysql',$argv[1]??'');$jobPath=realpath($argv[2]??'');
    facultyIntakeCheck($jobPath!==false && str_starts_with(str_replace('\\','/',$jobPath),$fixture['directory'].'/race-'),'Unsafe race path.');
    $job=json_decode(file_get_contents($jobPath),true,512,JSON_THROW_ON_ERROR);$prefix=substr($jobPath,0,-5);$actor=User::findOrFail($job['actor_id']);
    DB::listen(function($query)use($prefix):void{file_put_contents($prefix.'.queries.jsonl',json_encode(['time'=>microtime(true),'sql'=>$query->sql,'milliseconds'=>$query->time]).PHP_EOL,FILE_APPEND);});
    facultyIntakeWrite($prefix.'.ready.json',['connection_id'=>(int)DB::selectOne('SELECT CONNECTION_ID() AS id')->id]);
    $deadline=microtime(true)+20;while(!is_file(dirname($jobPath).'/go')){facultyIntakeCheck(microtime(true)<$deadline,'Race start timed out.');usleep(10000);}
    try{
        $record=match($job['action']){'faculty'=>app(FacultyConsultationRequestService::class)->submit($actor,$job['input']),
            'student'=>app(ConsultationRequestService::class)->submit($actor,$job['input']),default=>throw new RuntimeException('Unknown action.')};
        $result=['outcome'=>'saved','id'=>$record->id,'reference'=>$record->request_number,'source'=>$record->initiation_source];
    }catch(ValidationException $e){$result=['outcome'=>'rejected','status'=>422,'fields'=>array_keys($e->errors())];}
    catch(HttpException $e){$result=['outcome'=>'rejected','status'=>$e->getStatusCode()];}
    facultyIntakeWrite($prefix.'.result.json',$result);echo json_encode($result).PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,json_encode(['outcome'=>'error','type'=>get_class($error),'check'=>$error instanceof RuntimeException && !$error instanceof Illuminate\Database\QueryException?$error->getMessage():null,'driver_code'=>$error instanceof Illuminate\Database\QueryException?($error->errorInfo[1]??null):null]).PHP_EOL);exit(1);}
