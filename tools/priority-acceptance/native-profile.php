<?php

// Fixed, owned MySQL instance. No working connection, credentials, keys or storage.
$acceptanceRoot = dirname(__DIR__, 2);
$acceptanceRelative = '.tmp/priority-phase3b-acceptance-20261201';
$acceptanceDirectory = $acceptanceRoot.'/'.$acceptanceRelative;
$acceptanceSchema = 'consulta_acceptance_3b_20261201_r2';
$acceptanceData = str_replace('\\', '/', $acceptanceDirectory.'/mysql-data/');
if (!is_file($acceptanceDirectory.'/mysql.pid')) throw new RuntimeException('Owned MySQL instance is not running.');
$acceptanceAdmin = new PDO('mysql:host=127.0.0.1;port=18306;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$acceptanceIdentity = $acceptanceAdmin->query('SELECT @@port port, @@datadir datadir, @@server_uuid server_uuid, VERSION() version')->fetch(PDO::FETCH_ASSOC);
if ((int)$acceptanceIdentity['port'] !== 18306 || strtolower(str_replace('\\','/',$acceptanceIdentity['datadir'])) !== strtolower($acceptanceData)) throw new RuntimeException('MySQL instance isolation refused.');
$acceptanceInitialize = PHP_SAPI === 'cli' && ($argv[1] ?? '') === 'initialize';
if ($acceptanceInitialize) {
    if (is_file($acceptanceDirectory.'/credentials-r2.json') || $acceptanceAdmin->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '$acceptanceSchema'")->fetchColumn()) throw new RuntimeException('Fixture initialization refuses overwrite.');
    $credentials = ['password'=>bin2hex(random_bytes(24)), 'key'=>'base64:'.base64_encode(random_bytes(32))];
    file_put_contents($acceptanceDirectory.'/credentials-r2.json', json_encode($credentials, JSON_THROW_ON_ERROR));
    $acceptanceAdmin->exec("CREATE DATABASE `$acceptanceSchema` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $acceptanceAdmin->exec("CREATE USER 'consulta_acceptance_r2'@'127.0.0.1' IDENTIFIED BY ".$acceptanceAdmin->quote($credentials['password']));
    $acceptanceAdmin->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `$acceptanceSchema`.* TO 'consulta_acceptance_r2'@'127.0.0.1'");
}
if (!is_file($acceptanceDirectory.'/credentials-r2.json')) throw new RuntimeException('Initialize the disposable fixture first.');
$credentials = json_decode(file_get_contents($acceptanceDirectory.'/credentials-r2.json'), true, flags:JSON_THROW_ON_ERROR);
foreach (['storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache','workers'] as $directory) {
    if (!is_dir($acceptanceDirectory.'/'.$directory)) mkdir($acceptanceDirectory.'/'.$directory,0777,true);
}
$acceptanceEnvironment = [
    'PAO_DISABLE'=>'true','APP_ENV'=>'priority_acceptance','APP_DEBUG'=>'false','APP_URL'=>'http://127.0.0.1:8394',
    'APP_KEY'=>$credentials['key'],'APP_PREVIOUS_KEYS'=>'','DB_CONNECTION'=>'mysql','DB_HOST'=>'127.0.0.1',
    'DB_PORT'=>'18306','DB_DATABASE'=>$acceptanceSchema,'DB_URL'=>'','DB_SOCKET'=>'',
    'DB_USERNAME'=>$acceptanceInitialize?'root':'consulta_acceptance_r2','DB_PASSWORD'=>$acceptanceInitialize?'':$credentials['password'],
    'CACHE_STORE'=>'array','SESSION_DRIVER'=>'array','SESSION_COOKIE'=>'consulta_acceptance_3b','SESSION_DOMAIN'=>'',
    'QUEUE_CONNECTION'=>'sync','MAIL_MAILER'=>'array','LOG_CHANNEL'=>'single','AUTH_EMAIL_ENABLED'=>'false',
    'AUTH_REQUIRE_VERIFIED_EMAIL'=>'true','CONCERN_AI_ENABLED'=>'false','PRIORITY_AI_ENABLED'=>'false',
    'SESSION_SUMMARY_ENABLED'=>'false','SESSION_TRANSCRIPTION_ENABLED'=>'false','LARAVEL_STORAGE_PATH'=>$acceptanceDirectory.'/storage',
];
foreach (['CONFIG'=>'config','SERVICES'=>'services','PACKAGES'=>'packages','ROUTES'=>'routes','EVENTS'=>'events'] as $key=>$file) $acceptanceEnvironment['APP_'.$key.'_CACHE']=$acceptanceRelative.'/bootstrap/cache/'.$file.'.php';
foreach ($acceptanceEnvironment as $name=>$value) { putenv($name.'='.$value); $_ENV[$name]=$value; $_SERVER[$name]=$value; }
require $acceptanceRoot.'/vendor/autoload.php';
$app = require $acceptanceRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== $acceptanceSchema || (int)config('database.connections.mysql.port') !== 18306) throw new RuntimeException('Application database isolation refused.');

function acceptanceRequest(string $suffix): App\Models\ConsultationRequest
{
    $original = App\Models\ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
    $request = $original->replicate();
    $request->forceFill(['request_number'=>'CR-ACCEPTANCE-'.$suffix,'request_status'=>'submitted','priority'=>null,'concern_category_id'=>null,'reviewed_by'=>null,'reviewed_at'=>null,
        'concern_description'=>'Fictional native acceptance concern '.$suffix.': required assessment is blocked today.'])->save();
    $case = $original->consultationCase->replicate();
    $case->forceFill(['case_number'=>'CASE-ACCEPTANCE-'.$suffix,'consultation_request_id'=>$request->id,'case_status'=>'open','priority'=>null,'closed_at'=>null])->save();
    $assessment = $original->triageLog->replicate();
    $assessment->forceFill(['consultation_request_id'=>$request->id,'review_status'=>'pending','reviewed_by'=>null,'reviewed_at'=>null,'review_notes'=>null,
        'priority_ai_payload'=>null,'priority_ai_review'=>null,'priority_ai_revision'=>0,'priority_ai_generated_at'=>null])->save();
    return $request->fresh();
}

function acceptancePayload(App\Models\ConsultationRequest $request): array
{
    $raw=$flags=[];
    foreach (App\Services\PriorityAiService::FIELDS as $field) { $raw[$field]=['value'=>false,'evidence'=>'']; $flags[$field]=false; }
    return ['status'=>'ok','priority'=>'High','possible_urgent'=>true,'raw_evidence'=>$raw,'effective_flags'=>$flags,
        'resolved'=>['priority'=>'High','possible_urgent'=>true,'effective_flags'=>$flags], 'evidence_issues'=>[],
        'model'=>App\Services\PriorityAiService::MODEL,'model_digest'=>App\Services\PriorityAiService::DIGEST,'prompt_sha256'=>App\Services\PriorityAiService::PROMPT,
        'classifier_version'=>'hybrid-rubric-v0.2','rubric_version'=>'v2.1','input_sha256'=>hash('sha256',$request->concern_description),
        'timestamp'=>now('UTC')->toIso8601String(),'duration_seconds'=>0,'human_validation_required'=>true];
}

function acceptanceSuggestion(App\Models\ConsultationRequest $request): void
{
    $request->triageLog->update(['priority_ai_payload'=>acceptancePayload($request),'priority_ai_revision'=>1,'priority_ai_generated_at'=>now('UTC')]);
}

function acceptanceReview(App\Models\ConsultationRequest $request): array
{
    return ['revision'=>1,'input_sha256'=>hash('sha256',$request->concern_description),'decision'=>'accepted','priority'=>'High','possible_urgent'=>true];
}
