<?php
declare(strict_types=1);

$root=dirname(__DIR__,2);
$fixture=realpath(dirname(__DIR__,6).'/.tmp/class-meetings-20260921/browser');
if (PHP_SAPI!=='cli' || !$fixture || getenv('APP_ENV')!=='testing' || getenv('CLASS_MEETINGS_E2E_DISPOSABLE')!=='1'
    || realpath(getenv('CLASS_MEETINGS_E2E_FIXTURE') ?: '')!==$fixture
    || realpath(getenv('DB_DATABASE') ?: '')!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH') ?: '')!==$fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL')!=='http://127.0.0.1:8376' || getenv('SESSION_COOKIE')!=='consulta_class_meetings_fixture_8376') {
    throw new RuntimeException('Use only the exact disposable class-meeting browser fixture.');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class); $kernel->bootstrap();

use App\Models\{AcademicTerm, ClassOffering, ConcernCategory, ConsultationCase, ConsultationRequest, FacultyAssignment, FacultyAvailability, StudyLoad, Subject, User};
use App\Services\SmartSchedulingService;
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
    if (!method_exists(ClassOffering::class,'meetings') || !is_file($root.'/database/migrations/2026_09_21_000040_add_class_offering_meetings.php')) {
        throw new RuntimeException('Integrate the actual class-meeting implementation before preparing this fixture.');
    }
    if ($kernel->call('migrate',['--force'=>true,'--no-interaction'=>true])!==0) throw new RuntimeException('Fixture migration failed.');
    if (!Schema::hasTable('class_offering_meetings')) throw new RuntimeException('Class meetings were not migrated.');
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    if (ClassOffering::whereDoesntHave('meetings')->exists()) throw new RuntimeException('Seeder must create explicit authoritative meeting rows.');
    $student=User::where('email','student@consulta.ai')->firstOrFail();
    $otherStudent=User::where('email','student2@consulta.ai')->firstOrFail();
    $faculty=User::where('email','faculty@consulta.ai')->firstOrFail();
    $facultyTwo=User::where('email','faculty2@consulta.ai')->firstOrFail();
    $facultyThree=User::where('email','faculty3@consulta.ai')->firstOrFail();
    $facultyFour=User::where('email','faculty4@consulta.ai')->firstOrFail();
    $term=AcademicTerm::where('is_active',true)->sole();
    $subject=Subject::where('subject_code','IT311')->firstOrFail();
    // Preserve seeded identity/history; deactivate only fictional preexisting schedule conflicts.
    ClassOffering::query()->update(['status'=>'inactive']);
    FacultyAvailability::query()->update(['is_active'=>false]);
    $conflicts=[];
    foreach ([[$facultyTwo,'Wednesday','10:30','11:30','EDP-CONFLICT-WED'],[$facultyThree,'Friday','11:30','12:30','EDP-CONFLICT-FRI']] as [$teacher,$day,$start,$end,$edp]) {
        $offering=ClassOffering::create(['academic_term_id'=>$term->id,'subject_id'=>$subject->id,'edp_code'=>$edp,
            'program_code'=>'BSIT','section_code'=>'3X','day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,
            'room_or_link'=>'Room 410','delivery_mode'=>'Face-to-face','status'=>'active','schedule_revision'=>1]);
        $offering->meetings()->create(['position'=>1,'day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,
            'room_or_link'=>'Room 410','delivery_mode'=>'Face-to-face']);
        FacultyAssignment::create(['class_offering_id'=>$offering->id,'faculty_user_id'=>$teacher->id,'assignment_type'=>'instructor','is_active'=>true]);
        $conflicts[]=$offering->id;
    }
    $dates=[];
    foreach (['Wednesday','Friday'] as $day) $dates[$day]=SchoolTime::today()->next($day)->toDateString();
    $windows=[];
    // Existing fictional windows intentionally span classes added later by the administrator.
    // This exercises candidate rechecking independently of availability creation validation.
    foreach ([$faculty,$facultyFour] as $teacher) {
        foreach ($dates as $day=>$date) {
            $window=FacultyAvailability::create(['staff_user_id'=>$teacher->id,'availability_type'=>'specific_date','available_date'=>$date,
                'start_time'=>'08:00:00','end_time'=>'14:00:00','slot_duration_minutes'=>30,'mode'=>'Face-to-face',
                'location_or_link'=>'Faculty consultation room','is_active'=>true]);
            $windows[$teacher->id][$day]=$window->id;
        }
    }
    $category=ConcernCategory::where('category_code','academic_advising')->firstOrFail();
    $requests=[];
    foreach ([['student',$student,$facultyFour],['provider',$otherStudent,$faculty]] as [$key,$person,$teacher]) {
        $request=ConsultationRequest::create(['request_number'=>'CR-MULTIDAY-'.strtoupper($key),'student_id'=>$person->id,
            'academic_term_id'=>$term->id,'study_load_item_id'=>null,'concern_category_id'=>$category->id,
            'assigned_faculty_id'=>$teacher->id,'request_type'=>'general','concern_title'=>'Review the next academic project steps',
            'concern_description'=>'I would like to discuss my project plan and upcoming course requirements.',
            'priority'=>'Normal','preferred_mode'=>'Face-to-face','request_status'=>'faculty_review','submitted_at'=>now(),
            'reviewed_at'=>now(),'reviewed_by'=>$teacher->id,'faculty_note'=>'Reviewed academic consultation request.']);
        $case=ConsultationCase::create(['case_number'=>'CASE-MULTIDAY-'.strtoupper($key),'consultation_request_id'=>$request->id,
            'student_id'=>$person->id,'assigned_user_id'=>$teacher->id,'assigned_role'=>User::ROLE_FACULTY,
            'case_status'=>'open','priority'=>'Normal','opened_at'=>now(),'current_appointment_id'=>null]);
        $requests[$key]=['id'=>$request->id,'case_id'=>$case->id,'faculty_id'=>$teacher->id,'faculty_email'=>$teacher->email];
    }
    $state=['port'=>8376,'term_id'=>$term->id,'subject_id'=>$subject->id,'faculty_id'=>$faculty->id,
        'faculty_two_id'=>$facultyTwo->id,'faculty_three_id'=>$facultyThree->id,'student_id'=>$student->id,
        'study_load_id'=>StudyLoad::where('student_user_id',$student->id)->where('academic_term_id',$term->id)->sole()->id,
        'edp_code'=>'EDP-MWF-001','student_email'=>$student->email,'admin_email'=>'admin@consulta.ai','faculty_email'=>$faculty->email,
        'dates'=>$dates,'windows'=>$windows,'requests'=>$requests,'conflict_offering_ids'=>$conflicts,
        'meetings'=>[
            ['day_of_week'=>'Monday','start_time'=>'09:00','end_time'=>'10:00','room_or_link'=>'Room 301','delivery_mode'=>'Face-to-face'],
            ['day_of_week'=>'Wednesday','start_time'=>'10:00','end_time'=>'11:00','room_or_link'=>'Computer Laboratory 2','delivery_mode'=>'Face-to-face'],
            ['day_of_week'=>'Friday','start_time'=>'11:00','end_time'=>'12:00','room_or_link'=>'Room 305','delivery_mode'=>'Hybrid'],
        ]];
    file_put_contents($fixture.'/fixture-state.json',json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['initialized'=>true,'fixture_port'=>8376,'requests'=>count($requests)]).PHP_EOL;
    exit;
}
if (!in_array($mode,['state','candidates'],true) || !is_file($fixture.'/fixture-state.json')) throw new RuntimeException('Unknown mode or uninitialized fixture.');
$state=json_decode(file_get_contents($fixture.'/fixture-state.json'),true,512,JSON_THROW_ON_ERROR);
if ($mode==='candidates') {
    $output=[];
    foreach ($state['requests'] as $key=>$request) {
        $output[$key]=app(SmartSchedulingService::class)->recommendSlots(ConsultationRequest::findOrFail($request['id']),250)
            ->map(fn($slot)=>['key'=>$slot->key,'day'=>$slot->start->format('l'),'date'=>$slot->start->toDateString(),
                'start'=>$slot->start->format('H:i'),'end'=>$slot->end->format('H:i')])->all();
    }
    echo json_encode($output,JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
$output=[];
foreach (['class_offerings','class_offering_meetings','faculty_assignments','study_loads','study_load_items','availability_slots',
    'consultation_requests','consultation_cases','appointments','case_events','system_notifications','audit_logs'] as $table) {
    $output[$table]=DB::table($table)->orderBy('id')->get();
}
echo json_encode($output,JSON_THROW_ON_ERROR).PHP_EOL;
