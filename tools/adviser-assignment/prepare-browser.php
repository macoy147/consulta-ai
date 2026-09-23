<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$fixture = realpath(dirname(__DIR__, 6).'/.tmp/adviser-20260924/browser');
if (PHP_SAPI !== 'cli' || !$fixture || getenv('APP_ENV') !== 'testing' || getenv('ADVISER_E2E_DISPOSABLE') !== '1'
    || realpath(getenv('ADVISER_E2E_FIXTURE') ?: '') !== $fixture
    || realpath(getenv('DB_DATABASE') ?: '') !== $fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH') ?: '') !== $fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL') !== 'http://127.0.0.1:8378' || getenv('SESSION_COOKIE') !== 'consulta_adviser_fixture_8378') {
    throw new RuntimeException('Use only the exact disposable adviser browser fixture.');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\{AcademicTerm, IntakeRoute, StudentAdviserAssignment, StudyLoadItem, User};
use Illuminate\Support\Facades\{DB, Route, Schema};

if (!app()->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(config('database.connections.sqlite.database')) !== $fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path()) !== $fixture.DIRECTORY_SEPARATOR.'storage' || config('mail.default') !== 'array'
    || config('auth.email_enabled', false)) {
    throw new RuntimeException('Application isolation checks failed.');
}
$mode = $argv[1] ?? 'init';
if ($mode === 'init') {
    if (Schema::hasTable('users') || is_file($fixture.'/fixture-state.json')) throw new RuntimeException('Fixture already initialized; no reset is supported.');
    if (!class_exists(StudentAdviserAssignment::class) || !Route::has('admin.advisers.index') || !Route::has('admin.advisers.save')) {
        throw new RuntimeException('Integrate the actual adviser model, migration and routes first.');
    }
    if ($kernel->call('migrate', ['--force'=>true, '--no-interaction'=>true]) !== 0) throw new RuntimeException('Fixture migration failed.');
    if (!Schema::hasTable('student_adviser_assignments')) throw new RuntimeException('Actual adviser schema is missing.');
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    $users = User::whereIn('email', ['admin@consulta.ai','student@consulta.ai','student2@consulta.ai','faculty@consulta.ai','faculty2@consulta.ai','faculty3@consulta.ai','dean@consulta.ai','guidance@consulta.ai'])->get()->keyBy('email');
    $admin = $users['admin@consulta.ai'];
    $secondAdmin = User::create(['name'=>'Taylor Admin','display_name'=>'Taylor Admin','institutional_id'=>'ADM-8378',
        'email'=>'adviser.admin@consulta.test','password'=>'password123','role'=>User::ROLE_ADMIN,'account_status'=>'active']);
    $term = AcademicTerm::where('is_active', true)->sole();
    $historicalTerm = AcademicTerm::create(['term_name'=>'Second Semester 2025-2026','academic_year'=>'2025-2026','semester'=>'Second Semester',
        'start_date'=>'2026-01-05','end_date'=>'2026-05-30','is_active'=>false]);
    // Explicit synthetic prehistory. Runtime editing is exercised only through real HTTP endpoints.
    $historical = StudentAdviserAssignment::create(['student_user_id'=>$users['student@consulta.ai']->id,'academic_term_id'=>$historicalTerm->id,
        'mode'=>'assigned','faculty_user_id'=>$users['faculty3@consulta.ai']->id,'revision'=>1,'updated_by'=>$admin->id]);
    $subjectItem = StudyLoadItem::whereHas('studyLoad', fn($q)=>$q->where('student_user_id',$users['student@consulta.ai']->id)->where('academic_term_id',$term->id))
        ->whereHas('classOffering', fn($q)=>$q->where('edp_code','EDP-311-A'))->sole();
    $state = ['fixture_only'=>true,'port'=>8378,'term_id'=>$term->id,'historical_term_id'=>$historicalTerm->id,
        'historical_assignment_id'=>$historical->id,'subject_item_id'=>$subjectItem->id,
        'users'=>$users->map(fn($u)=>['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'role'=>$u->role])->all(),
        'second_admin'=>['id'=>$secondAdmin->id,'email'=>$secondAdmin->email],
        'intake_routes'=>IntakeRoute::orderBy('id')->get(['id','route_code','mode','recipient_user_id','revision'])->toArray()];
    file_put_contents($fixture.'/fixture-state.json', json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['initialized'=>true,'fixture_port'=>8378,'historical_rows'=>1],JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
if ($mode !== 'state' || !is_file($fixture.'/fixture-state.json')) throw new RuntimeException('Unknown mode or uninitialized fixture.');
$output = [];
foreach (['academic_terms','subjects','class_offerings','class_offering_meetings','faculty_assignments','study_loads','study_load_items',
    'availability_slots','student_adviser_assignments','intake_routes','consultation_requests','consultation_cases','appointments',
    'case_events','routing_decisions','ai_assessments','audit_logs','system_notifications'] as $table) {
    $output[$table] = DB::table($table)->orderBy('id')->get();
}
$output['users'] = User::withTrashed()->orderBy('id')->get(['id','name','email','role','position_title','account_status','deleted_at'])->toArray();
echo json_encode($output,JSON_THROW_ON_ERROR).PHP_EOL;
