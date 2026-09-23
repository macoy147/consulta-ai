<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$fixture=realpath(dirname(__DIR__,6).'/.tmp/faculty-intake-20260924/browser/fixture');
if(PHP_SAPI!=='cli' || !$root || !$fixture || getenv('APP_ENV')!=='testing' || getenv('FACULTY_INTAKE_E2E_DISPOSABLE')!=='1'
    || realpath(getenv('FACULTY_INTAKE_E2E_FIXTURE')?:'')!==$fixture
    || realpath(getenv('DB_DATABASE')?:'')!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH')?:'')!==$fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL')!=='http://127.0.0.1:8381' || getenv('SESSION_COOKIE')!=='consulta_faculty_intake_fixture_8381')
    throw new RuntimeException('Use only the exact private Faculty-intake browser fixture.');
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);$kernel->bootstrap();

use App\Models\{ConsultationRequest,RequestClarification,StudentAdviserAssignment,User};
use Illuminate\Support\Facades\{DB,Route,Schema};

if(!app()->environment('testing') || config('database.default')!=='sqlite'
    || realpath(config('database.connections.sqlite.database'))!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path())!==$fixture.DIRECTORY_SEPARATOR.'storage' || config('mail.default')!=='array' || config('auth.email_enabled',false))
    throw new RuntimeException('Application isolation checks failed.');
$mode=$argv[1]??'init';
if($mode==='init'){
    if(Schema::hasTable('users') || is_file($fixture.'/fixture-state.json'))throw new RuntimeException('Fixture already initialized; no reset is supported.');
    if(!Route::has('faculty.requests.create') || !Route::has('faculty.requests.selection') || !Route::has('faculty.requests.store'))
        throw new RuntimeException('Integrate actual Faculty intake routes first.');
    if($kernel->call('migrate',['--force'=>true,'--no-interaction'=>true])!==0 || !Schema::hasColumn('consultation_requests','initiation_source'))
        throw new RuntimeException('Actual090 migration is required.');
    if(!app(App\Services\ConcernModelReader::class)->available())throw new RuntimeException('Existing local concern models must be available; this helper does not download models.');
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    $primary=ConsultationRequest::where('request_number','CR-DEMO-001')->sole();
    $adviser=User::where('email','faculty2@consulta.ai')->sole();
    StudentAdviserAssignment::create(['student_user_id'=>$primary->student_id,'academic_term_id'=>$primary->academic_term_id,
        'mode'=>'assigned','faculty_user_id'=>$adviser->id,'revision'=>1]);
    $outsider=User::factory()->create(['name'=>'Riley Outside','display_name'=>'Riley Outside','email'=>'faculty-intake-outsider@consulta.ai',
        'role'=>'student','account_status'=>'active','institutional_id'=>'FI-OUTSIDE-001']);
    $state=['fixture_only'=>true,'port'=>8381,'primary_request_id'=>$primary->id,'class_id'=>$primary->studyLoadItem->class_offering_id,
        'item_id'=>$primary->study_load_item_id,'student_id'=>$primary->student_id,'student_name'=>$primary->student->name,
        'faculty_id'=>$primary->assigned_faculty_id,'faculty_name'=>$primary->faculty->name,'adviser_id'=>$adviser->id,'adviser_name'=>$adviser->name,
        'outsider_id'=>$outsider->id,'outsider_name'=>$outsider->name,
        'other_student_id'=>(int)User::where('email','student2@consulta.ai')->value('id')];
    file_put_contents($fixture.'/fixture-state.json',json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['initialized'=>true,'port'=>8381,'actual_routes'=>true,'actual_models_available'=>true]).PHP_EOL;exit;
}
if($mode!=='state' || !is_file($fixture.'/fixture-state.json'))throw new RuntimeException('Unknown mode or uninitialized fixture.');
$output=[];
foreach(['consultation_requests','consultation_cases','appointments','ai_assessments','request_clarifications','case_events','audit_logs','system_notifications'] as $table)
    $output[$table]=DB::table($table)->orderBy('id')->get();
$output['decoded_rounds']=RequestClarification::orderBy('id')->get()->map(fn($round)=>['id'=>$round->id,'request_id'=>$round->consultation_request_id,
    'status'=>$round->status,'revision'=>$round->revision,'question'=>$round->question,'response'=>$round->response]);
echo json_encode($output,JSON_THROW_ON_ERROR).PHP_EOL;
