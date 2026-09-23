<?php
declare(strict_types=1);

// Guarded fictional browser fixture. It never resets or uses a working database.
$root=dirname(__DIR__,2);
$fixture=realpath(dirname(__DIR__,6).'/.tmp/faculty-import-acceptance-20260924/browser');
if(PHP_SAPI!=='cli' || !$fixture || getenv('APP_ENV')!=='testing' || getenv('FACULTY_IMPORT_E2E_DISPOSABLE')!=='1'
    || realpath(getenv('FACULTY_IMPORT_E2E_FIXTURE')?:'')!==$fixture
    || realpath(getenv('DB_DATABASE')?:'')!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH')?:'')!==$fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL')!=='http://127.0.0.1:8380' || getenv('SESSION_COOKIE')!=='consulta_faculty_import_fixture_8380'){
    throw new RuntimeException('Use only the exact disposable Faculty-import browser fixture.');
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$kernel=$app->make(Illuminate\Contracts\Console\Kernel::class);$kernel->bootstrap();

use App\Models\{AcademicTerm,ClassOffering,FacultyAssignment,FacultyAvailability,StudyLoad,StudyLoadItem,Subject,User};
use App\Services\SmartSchedulingService;
use App\Support\SchoolTime;
use Illuminate\Support\Facades\{DB,Route,Schema,Storage};

if(!app()->environment('testing') || config('database.default')!=='sqlite'
    || realpath(config('database.connections.sqlite.database'))!==$fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path())!==$fixture.DIRECTORY_SEPARATOR.'storage' || config('mail.default')!=='array'
    || config('auth.email_enabled',false))throw new RuntimeException('Application isolation failed.');
$mode=$argv[1]??'init';
if($mode==='init'){
    if(Schema::hasTable('users') || is_file($fixture.'/fixture-state.json'))throw new RuntimeException('Existing fixture is preserved; no reset is supported.');
    if(!class_exists(App\Services\TeachingLoadImportMatcher::class) || !Route::has('admin.academic.teaching-import')
        || !is_file($root.'/database/migrations/2026_09_24_000080_add_faculty_assignment_verification.php')){
        throw new RuntimeException('Wait for actual Faculty-import integration; no private overlay is supported.');
    }
    if($kernel->call('migrate',['--force'=>true,'--no-interaction'=>true])!==0)throw new RuntimeException('Fixture migration failed.');
    if(!Schema::hasColumn('faculty_assignments','verified_schedule_revision'))throw new RuntimeException('Actual assignment provenance schema missing.');
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    $expected=json_decode(file_get_contents($fixture.'/expected.json'),true,512,JSON_THROW_ON_ERROR);
    if(($expected['fixture_only']??false)!==true || $expected['port']!==8380)throw new RuntimeException('Unexpected synthetic expected data.');
    $faculty=User::create(['name'=>$expected['fields']['faculty_name'],'display_name'=>$expected['fields']['faculty_name'],
        'institutional_id'=>$expected['fields']['faculty_id'],'department_name'=>$expected['fields']['department'],
        'email'=>$expected['faculty_email'],'password'=>'password123','role'=>User::ROLE_FACULTY,'account_status'=>'active']);
    DB::table('staff_profiles')->insert(['user_id'=>$faculty->id,'employee_number'=>$faculty->institutional_id,
        'department_name'=>$faculty->department_name,'can_accept_consultations'=>true,'created_at'=>now(),'updated_at'=>now()]);
    $student=User::create(['name'=>'Casey Example','display_name'=>'Casey Example','institutional_id'=>'00838001',
        'email'=>'casey.student@consulta.test','password'=>'password123','role'=>User::ROLE_STUDENT,'account_status'=>'active']);
    $secondAdmin=User::create(['name'=>'Taylor Admin','display_name'=>'Taylor Admin','institutional_id'=>'ADM-8380',
        'email'=>'teaching.admin@consulta.test','password'=>'password123','role'=>User::ROLE_ADMIN,'account_status'=>'active']);
    $term=AcademicTerm::where('is_active',true)->sole();
    if($term->academic_year!==$expected['fields']['school_year'] || $term->semester!==$expected['fields']['semester']){
        throw new RuntimeException('Actual fixture term and source must agree.');
    }
    $offerings=[];
    foreach($expected['offerings'] as $row){
        $subject=Subject::firstOrCreate(['subject_code'=>$row['subject_code']],['subject_title'=>$row['subject_title'],'units'=>$row['catalog_units'],'is_active'=>true]);
        [$day,$start,$end,$room]=$row['meetings'][0];
        $offering=ClassOffering::create(['academic_term_id'=>$term->id,'subject_id'=>$subject->id,'edp_code'=>$row['edp_code'],
            'program_code'=>'BSIT','section_code'=>$row['section'],'day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,
            'room_or_link'=>$room,'delivery_mode'=>'Face-to-face','status'=>'active','schedule_revision'=>1]);
        foreach($row['meetings'] as $index=>[$day,$start,$end,$room]){
            $offering->meetings()->create(['position'=>$index+1,'day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,
                'room_or_link'=>$room,'delivery_mode'=>'Face-to-face']);
        }
        $assignment=null;
        if($row['initial_assignment']!=='none'){
            $assignment=FacultyAssignment::create(['class_offering_id'=>$offering->id,'faculty_user_id'=>$faculty->id,
                'assignment_type'=>'instructor','is_active'=>$row['initial_assignment']==='active']);
        }
        $offerings[$row['edp_code']]=['id'=>$offering->id,'subject_id'=>$subject->id,'assignment_id'=>$assignment?->id,
            'initial_assignment'=>$row['initial_assignment'],'schedule_revision'=>1];
    }
    foreach([['Monday','07:00','10:00'],['Wednesday','07:00','10:00'],['Friday','09:00','13:00'],['Tuesday','12:00','15:00'],['Thursday','12:00','15:00']] as [$day,$start,$end]){
        FacultyAvailability::create(['staff_user_id'=>$faculty->id,'day_of_week'=>$day,'start_time'=>$start,'end_time'=>$end,
            'availability_type'=>'recurring','slot_duration_minutes'=>30,'mode'=>'Face-to-face','location_or_link'=>'Fictional consultation room',
            'effective_from'=>SchoolTime::today(),'effective_until'=>SchoolTime::today()->addMonths(3),'is_active'=>true]);
    }
    $load=StudyLoad::create(['student_user_id'=>$student->id,'academic_term_id'=>$term->id,'program_code'=>'BSIT','program_name'=>'Fictional Computing',
        'year_level'=>'1','section_code'=>'A1','enrollment_status'=>'officially_enrolled','source_reference'=>'FIXTURE-8380-ENROLLMENT',
        'verified_at'=>now(),'enrollment_revision'=>1]);
    $item=StudyLoadItem::create(['study_load_id'=>$load->id,'class_offering_id'=>$offerings['00071']['id'],'enrollment_status'=>'enrolled']);
    $paths=['faculty'=>'ocr/teaching-load/'.$faculty->id.'/draft.json','student'=>'ocr/study-load/'.$student->id.'/draft.json'];
    $hashes=[];
    foreach($paths as $kind=>$relative){
        $draft=['document_type'=>$kind==='faculty'?'teaching_load':'study_load','verified'=>false,'reader'=>'tesseract',
            'is_sample'=>false,'review_confirmed'=>true,'subjects'=>[],
            'fields'=>$kind==='faculty'?$expected['fields']:['student_name'=>$student->name,'student_id'=>$student->institutional_id],
            'raw_text'=>'PRIVATE OWNER DRAFT - separate from institutional-source import'];
        $bytes=json_encode($draft,JSON_THROW_ON_ERROR);Storage::disk('local')->put($relative,$bytes);$hashes[$kind]=hash('sha256',$bytes);
    }
    $state=['fixture_only'=>true,'port'=>8380,'faculty_id'=>$faculty->id,'faculty_email'=>$faculty->email,
        'student_id'=>$student->id,'student_email'=>$student->email,'student_item_id'=>$item->id,'term_id'=>$term->id,
        'second_admin_id'=>$secondAdmin->id,'second_admin_email'=>$secondAdmin->email,'offerings'=>$offerings,
        'owner_draft_paths'=>$paths,'owner_draft_hashes'=>$hashes];
    file_put_contents($fixture.'/fixture-state.json',json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['initialized'=>true,'port'=>8380,'printed_rows'=>4,'groups'=>3,'omitted_offerings'=>2]).PHP_EOL;
    exit;
}
if($mode!=='state' || !is_file($fixture.'/fixture-state.json'))throw new RuntimeException('Unknown mode or uninitialized fixture.');
$state=json_decode(file_get_contents($fixture.'/fixture-state.json'),true,512,JSON_THROW_ON_ERROR);
$output=[];
foreach(['users','staff_profiles','academic_terms','subjects','class_offerings','class_offering_meetings','faculty_assignments','study_loads','study_load_items',
    'availability_slots','consultation_requests','consultation_cases','appointments','ai_assessments','routing_decisions','case_events','audit_logs','system_notifications'] as $table){
    $query=DB::table($table)->orderBy('id');
    if($table==='users')$query->select(['id','name','email','institutional_id','role','account_status','deleted_at']);
    $output[$table]=$query->get();
}
$output['owner_draft_hashes']=[];
foreach($state['owner_draft_paths'] as $kind=>$relative)$output['owner_draft_hashes'][$kind]=hash('sha256',Storage::disk('local')->get($relative));
$output['faculty_slots']=app(SmartSchedulingService::class)->previewFacultySlots($state['faculty_id'],500)->map(fn($slot)=>[
    'date'=>$slot->slot_date->format('Y-m-d'),'day'=>$slot->slot_date->format('l'),'start_time'=>$slot->start_time,
    'end_time'=>$slot->end_time,'status'=>$slot->slot_status]);
echo json_encode($output,JSON_THROW_ON_ERROR).PHP_EOL;
