<?php

// Explicit disposable browser profile. Never load working credentials, storage or keys.
// Usage: php tools/priority-ui/browser-fixture.php init
// Then: php -S 127.0.0.1:8393 -t public tools/priority-ui/browser-fixture.php
$root = dirname(__DIR__, 2);
$relative = '.tmp/priority-phase3b-20261201/browser';
$fixture = $root.'/'.$relative;
$initializing = PHP_SAPI === 'cli' && ($argv[1] ?? '') === 'init';
if ($initializing) {
    if (file_exists($fixture.'/fixture.sqlite') || file_exists($fixture.'/key')) throw new RuntimeException('Fixture already exists; initialization refuses to overwrite it.');
    foreach (['storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','bootstrap/cache'] as $directory) {
        if (!is_dir($fixture.'/'.$directory)) mkdir($fixture.'/'.$directory,0777,true);
    }
    file_put_contents($fixture.'/key','base64:'.base64_encode(random_bytes(32)));
    touch($fixture.'/fixture.sqlite');
}
if (!is_file($fixture.'/fixture.sqlite') || !is_file($fixture.'/key')) throw new RuntimeException('Initialize the explicit browser fixture first.');
$environment = [
    'PAO_DISABLE'=>'true','APP_ENV'=>'priority_ui_fixture','APP_DEBUG'=>'false','APP_URL'=>'http://127.0.0.1:8393',
    'APP_KEY'=>trim(file_get_contents($fixture.'/key')),'APP_PREVIOUS_KEYS'=>'','DB_CONNECTION'=>'sqlite',
    'DB_DATABASE'=>$fixture.'/fixture.sqlite','DB_URL'=>'','CACHE_STORE'=>'file','SESSION_DRIVER'=>'file',
    'SESSION_COOKIE'=>'consulta_priority_ui_fixture','SESSION_DOMAIN'=>'','SESSION_SECURE_COOKIE'=>'false',
    'QUEUE_CONNECTION'=>'sync','MAIL_MAILER'=>'array','LOG_CHANNEL'=>'single','AUTH_EMAIL_ENABLED'=>'false',
    'AUTH_REQUIRE_VERIFIED_EMAIL'=>'true','CONCERN_AI_ENABLED'=>'false','PRIORITY_AI_ENABLED'=>'true',
    'SESSION_SUMMARY_ENABLED'=>'false','SESSION_TRANSCRIPTION_ENABLED'=>'false','LARAVEL_STORAGE_PATH'=>$fixture.'/storage',
];
foreach (['CONFIG'=>'config','SERVICES'=>'services','PACKAGES'=>'packages','ROUTES'=>'routes','EVENTS'=>'events'] as $key=>$file) $environment['APP_'.$key.'_CACHE']=$relative.'/bootstrap/cache/'.$file.'.php';
foreach ($environment as $name=>$value) { putenv($name.'='.$value); $_ENV[$name]=$value; $_SERVER[$name]=$value; }
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $fixture.'/fixture.sqlite') throw new RuntimeException('Isolation check failed.');
if ($initializing) {
    Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true]);
    Illuminate\Support\Facades\Artisan::call('db:seed',['--class'=>Database\Seeders\ConsultaDemoSeeder::class,'--force'=>true]);
    App\Models\User::query()->update(['email_verified_at'=>now()]); // Fictional verified fixture users only; no registration bypass.
    $request = App\Models\ConsultationRequest::where('request_number','CR-DEMO-001')->firstOrFail();
    $request->update(['concern_description'=>'Fictional browser concern: my required project is blocked today.','priority'=>null,'concern_category_id'=>null]);
    $request->consultationCase->update(['priority'=>null]);
    foreach (['unavailable','low'] as $scenario) {
        $copy=$request->replicate(); $copy->forceFill(['request_number'=>'CR-BROWSER-'.strtoupper($scenario),'concern_description'=>'Fictional browser concern ['.$scenario.']: review the academic impact.'])->save();
        $case=$request->consultationCase->replicate(); $case->forceFill(['case_number'=>'CASE-BROWSER-'.strtoupper($scenario),'consultation_request_id'=>$copy->id])->save();
        $assessment=$request->triageLog->replicate(); $assessment->forceFill(['consultation_request_id'=>$copy->id])->save();
    }
    echo "Initialized disposable SQLite fixture; Qwen transport is stubbed; real auth/CSRF/HITL routes are used.\n";
    exit;
}
if (PHP_SAPI !== 'cli-server' || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8393') throw new RuntimeException('Fixture HTTP host refused.');
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (is_file($root.'/public/'.$path)) return false;
$app->instance(App\Services\PriorityAiService::class, new class extends App\Services\PriorityAiService {
    public function classifyPriority(string $text): array
    {
        if (str_contains($text,'[unavailable]')) return ['status'=>'unavailable','priority'=>null,'possible_urgent'=>null,'error'=>['code'=>'fixture_unavailable'],'input_sha256'=>hash('sha256',$text),'human_validation_required'=>true];
        $raw=$flags=[];
        foreach (self::FIELDS as $field) { $raw[$field]=['value'=>false,'evidence'=>'']; $flags[$field]=false; }
        $raw[self::FIELDS[0]]=['value'=>true,'evidence'=>'<script>unsupported fixture excerpt</script>'];
        $label=str_contains($text,'[low]')?'Low':'High';
        return ['status'=>'ok','priority'=>$label,'possible_urgent'=>$label==='High','raw_evidence'=>$raw,'effective_flags'=>$flags,
            'evidence_issues'=>[['field'=>self::FIELDS[0],'issue'=>'true_excerpt_not_verbatim']],
            'resolved'=>['priority'=>$label,'possible_urgent'=>$label==='High','effective_flags'=>$flags,'raw_contradiction'=>true,'consistency_failures'=>['routine_only_with_current_impact']],
            'model'=>self::MODEL,'model_digest'=>self::DIGEST,'prompt_sha256'=>self::PROMPT,'classifier_version'=>'hybrid-rubric-v0.2','rubric_version'=>'v2.1',
            'input_sha256'=>hash('sha256',$text),'timestamp'=>now('UTC')->toIso8601String(),'duration_seconds'=>0,'human_validation_required'=>true];
    }
});
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
$response=$kernel->handle($request=Illuminate\Http\Request::capture());
$response->send(); $kernel->terminate($request,$response);
