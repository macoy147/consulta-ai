<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$fixture=realpath(dirname(__DIR__,6).'/.tmp/repeated-browser-20260921');
if (PHP_SAPI!=='cli' || !$fixture || getenv('APP_ENV')!=='testing' || getenv('REPEATED_E2E_DISPOSABLE')!=='1'
    || realpath(getenv('REPEATED_E2E_FIXTURE') ?: '')!==$fixture
    || realpath(getenv('DB_DATABASE') ?: '')!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH') ?: '')!==$fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL')!=='http://127.0.0.1:8375' || getenv('SESSION_COOKIE')!=='consulta_repeated_fixture_8375') {
    throw new RuntimeException('Use only the exact disposable repeated-appointment browser fixture.');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();
use App\Models\{AppointmentSchedule, CaseNote, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAvailability, Referral, User};
use App\Services\ActionPlanService;
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{DB, Schema};
if (!app()->environment('testing') || config('database.default')!=='sqlite'
    || realpath(config('database.connections.sqlite.database'))!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path())!==$fixture.DIRECTORY_SEPARATOR.'storage' || config('mail.default')!=='array') {
    throw new RuntimeException('Application isolation checks failed.');
}
$mode=$argv[1] ?? 'init';
if ($mode==='init') {
    if (Schema::hasTable('users') || is_file($fixture.'/fixture-state.json')) throw new RuntimeException('Fixture already initialized; no reset is supported.');
    if ($kernel->call('migrate',['--force'=>true,'--no-interaction'=>true])!==0) throw new RuntimeException('Fixture migration failed.');
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    $student=User::where('email','student@consulta.ai')->firstOrFail();
    $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
    $guidance=User::where('email','guidance@consulta.ai')->firstOrFail();
    $case=ConsultationCase::where('case_number','CASE-DEMO-001')->firstOrFail();
    $case->request->update(['request_status'=>'appointment_confirmed','reviewed_at'=>now()->subHours(3),
        'reviewed_by'=>$faculty->id,'faculty_note'=>'Reviewed academic planning request.']);
    $case->update(['case_status'=>'appointment_confirmed']);
    ClassOffering::query()->update(['status'=>'inactive']);
    FacultyAvailability::where('staff_user_id',$faculty->id)->update(['is_active'=>false]);
    $date=SchoolTime::today()->addDay()->toDateString();
    FacultyAvailability::create(['staff_user_id'=>$faculty->id,'availability_type'=>'specific_date','available_date'=>$date,
        'start_time'=>'14:00:00','end_time'=>'17:00:00','slot_duration_minutes'=>30,'mode'=>'Face-to-face',
        'location_or_link'=>'Faculty consultation room','is_active'=>true]);
    // Fictional setup only: a meeting whose end is already past, so attendance uses the normal application action.
    $first=AppointmentSchedule::create(['consultation_case_id'=>$case->id,'meeting_number'=>1,'student_id'=>$student->id,
        'provider_user_id'=>$faculty->id,'proposed_by'=>$faculty->id,'revision'=>1,'status'=>'confirmed',
        'scheduled_start'=>now()->subHours(2),'scheduled_end'=>now()->subMinutes(90),'student_confirmed_at'=>now()->subHours(3),
        'mode'=>'Face-to-face','location_or_link'=>'Faculty consultation room','faculty_note'=>'Review the project outline.']);
    $case->update(['current_appointment_id'=>$first->id]);
    $privateNote=CaseNote::create(['consultation_case_id'=>$case->id,'author_user_id'=>$faculty->id,'note_type'=>'consultation',
        'title'=>'Faculty working note','content'=>'Compare the revised outline with the assessment rubric.','visibility_scope'=>'case_team']);
    $sharedNote=CaseNote::create(['consultation_case_id'=>$case->id,'author_user_id'=>$faculty->id,'note_type'=>'follow_up',
        'title'=>'Preparation for follow-up','content'=>'Bring the revised project outline to the next consultation.','visibility_scope'=>'student_visible']);
    $plan=app(ActionPlanService::class)->createDraft($case->fresh(),$faculty,['title'=>'Project preparation',
        'items'=>[['text'=>'Prepare the revised project outline.','due_on'=>SchoolTime::today()->addDays(2)->toDateString()]]]);
    app(ActionPlanService::class)->publish($plan,$faculty,1);
    $referral=Referral::create(['referral_number'=>'RF-BROWSER-MEETINGS','consultation_case_id'=>$case->id,'referred_by'=>$faculty->id,
        'target_role'=>$guidance->role,'target_user_id'=>$guidance->id,'reason'=>'Review available student support.',
        'minimum_necessary_summary'=>'The student requested information about available support.','status'=>'resolved',
        'referred_at'=>now()->subDay(),'resolved_at'=>now()->subHours(3)]);
    $state=['case_id'=>$case->id,'request_id'=>$case->consultation_request_id,'first_appointment_id'=>$first->id,
        'plan_id'=>$plan->id,'task_id'=>$plan->items()->sole()->id,'referral_id'=>$referral->id,
        'private_note_id'=>$privateNote->id,'shared_note_id'=>$sharedNote->id,'available_date'=>$date,
        'student_email'=>$student->email,'faculty_email'=>$faculty->email,'guidance_email'=>$guidance->email,
        'unrelated_email'=>'faculty2@consulta.ai','other_student_email'=>'student2@consulta.ai'];
    file_put_contents($fixture.'/fixture-state.json',json_encode($state,JSON_PRETTY_PRINT));
    echo json_encode(['initialized'=>true,'case_id'=>$case->id,'fixture_port'=>8375]).PHP_EOL;
    exit;
}
if ($mode!=='state' || !is_file($fixture.'/fixture-state.json')) throw new RuntimeException('Unknown mode or uninitialized fixture.');
$state=json_decode(file_get_contents($fixture.'/fixture-state.json'),true,512,JSON_THROW_ON_ERROR);
$case=ConsultationCase::findOrFail($state['case_id']);
$tables=['appointments','case_notes','case_action_plans','case_action_plan_items','case_events','system_notifications'];
$records=[];
foreach ($tables as $table) {
    $query=DB::table($table);
    if ($table==='case_action_plan_items') $query->where('case_action_plan_id',$state['plan_id']);
    else $query->where('consultation_case_id',$case->id);
    $records[$table]=$query->orderBy('id')->get();
}
echo json_encode(['case'=>$case->getAttributes(),'request'=>$case->request->getAttributes(),'records'=>$records],JSON_THROW_ON_ERROR).PHP_EOL;
