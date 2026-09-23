<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$fixture=realpath(dirname(__DIR__,6).'/.tmp/clarification-20260924/browser');
if(PHP_SAPI!=='cli' || !$fixture || getenv('APP_ENV')!=='testing' || getenv('CLARIFICATION_E2E_DISPOSABLE')!=='1'
    || realpath(getenv('CLARIFICATION_E2E_FIXTURE')?:'')!==$fixture
    || realpath(getenv('DB_DATABASE')?:'')!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH')?:'')!==$fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL')!=='http://127.0.0.1:8379' || getenv('SESSION_COOKIE')!=='consulta_clarification_fixture_8379'){
    throw new RuntimeException('Use only the exact disposable clarification browser fixture.');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\{ConsultationRequest,RequestClarification,User};
use Illuminate\Support\Facades\{DB,Route,Schema};

if(!app()->environment('testing') || config('database.default')!=='sqlite'
    || realpath(config('database.connections.sqlite.database'))!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path())!==$fixture.DIRECTORY_SEPARATOR.'storage' || config('mail.default')!=='array'
    || config('auth.email_enabled',false)){
    throw new RuntimeException('Application isolation checks failed.');
}
$mode=$argv[1]??'init';
if($mode==='init'){
    if(Schema::hasTable('users') || is_file($fixture.'/fixture-state.json'))throw new RuntimeException('Fixture already initialized; no reset is supported.');
    if(!class_exists(RequestClarification::class) || !Route::has('faculty.requests.clarifications.ask') || !Route::has('student.requests.clarifications.reply')){
        throw new RuntimeException('Integrate actual clarification routes and models first.');
    }
    if($kernel->call('migrate',['--force'=>true,'--no-interaction'=>true])!==0)throw new RuntimeException('Fixture migration failed.');
    if(!Schema::hasTable('request_clarifications'))throw new RuntimeException('Actual clarification schema missing.');
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    $primary=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
    $requests=['primary'=>['id'=>$primary->id,'case_id'=>$primary->consultationCase->id]];
    // Fictional initial records only; acceptance mutations use real HTTP forms.
    foreach(['cancel'=>'Clarification about project presentation format','separate'=>'Clarification about a separate course requirement'] as $kind=>$title){
        $copy=$primary->replicate();
        $copy->fill(['request_number'=>'CR-CLARIFICATION-'.strtoupper($kind),'concern_title'=>$title])->save();
        $case=$primary->consultationCase->replicate();
        $case->fill(['case_number'=>'CASE-CLARIFICATION-'.strtoupper($kind),'consultation_request_id'=>$copy->id])->save();
        $assessment=$primary->triageLog->replicate();$assessment->consultation_request_id=$copy->id;$assessment->save();
        $requests[$kind]=['id'=>$copy->id,'case_id'=>$case->id];
    }
    $users=User::whereIn('email',['admin@consulta.ai','student@consulta.ai','student2@consulta.ai','faculty@consulta.ai','faculty2@consulta.ai','dean@consulta.ai','guidance@consulta.ai'])->get()->keyBy('email');
    $state=['fixture_only'=>true,'port'=>8379,'requests'=>$requests,
        'policy_category_id'=>(int)DB::table('concern_categories')->where('category_code','policy_exception')->value('id'),
        'users'=>$users->map(fn($u)=>['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->role])->all()];
    file_put_contents($fixture.'/fixture-state.json',json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['initialized'=>true,'fixture_port'=>8379,'fictional_requests'=>count($requests)]).PHP_EOL;
    exit;
}
if($mode!=='state' || !is_file($fixture.'/fixture-state.json'))throw new RuntimeException('Unknown mode or uninitialized fixture.');
$output=[];
foreach(['consultation_requests','consultation_cases','appointments','ai_assessments','request_clarifications','case_events','audit_logs','system_notifications'] as $table){
    $output[$table]=DB::table($table)->orderBy('id')->get();
}
$output['decoded_rounds']=RequestClarification::orderBy('id')->get()->map(fn($round)=>[
    'id'=>$round->id,'request_id'=>$round->consultation_request_id,'status'=>$round->status,'revision'=>$round->revision,
    'question'=>$round->question,'response'=>$round->response,'cancellation_reason'=>$round->cancellation_reason
]);
echo json_encode($output,JSON_THROW_ON_ERROR).PHP_EOL;
