<?php

require __DIR__.'/native-profile.php';
$name=$argv[1] ?? '';
if (!preg_match('/^[a-z0-9-]+$/',$name)) throw new RuntimeException('Worker identifier refused.');
$request=App\Models\ConsultationRequest::findOrFail((int)($argv[2] ?? 0));
$actor=$request->faculty;
$input=acceptanceReview($request);
Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout=10');
file_put_contents($acceptanceDirectory.'/workers/'.$name.'.ready',json_encode(['connection_id'=>Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() id')->id]));
$started=microtime(true);
try {
    app(App\Services\PriorityAiReviewService::class)->review($request,$actor,$input);
    $result=['status'=>200];
} catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
    $result=['status'=>$error->getStatusCode(),'type'=>get_class($error)];
} catch (Throwable $error) {
    $result=['status'=>500,'type'=>get_class($error),'code'=>$error->getCode()];
}
$result['seconds']=microtime(true)-$started;
file_put_contents($acceptanceDirectory.'/workers/'.$name.'.json',json_encode($result,JSON_THROW_ON_ERROR));
echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
