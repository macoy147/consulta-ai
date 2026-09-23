<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$fixture = realpath(dirname(__DIR__, 6).'/.tmp/ocr-import-20260921/browser');
if (PHP_SAPI !== 'cli' || !$fixture || getenv('APP_ENV') !== 'testing' || getenv('OCR_IMPORT_E2E_DISPOSABLE') !== '1'
    || realpath(getenv('OCR_IMPORT_E2E_FIXTURE') ?: '') !== $fixture
    || realpath(getenv('DB_DATABASE') ?: '') !== $fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(getenv('LARAVEL_STORAGE_PATH') ?: '') !== $fixture.DIRECTORY_SEPARATOR.'storage'
    || getenv('APP_URL') !== 'http://127.0.0.1:8377' || getenv('SESSION_COOKIE') !== 'consulta_ocr_import_fixture_8377') {
    throw new RuntimeException('Use only the exact disposable OCR-import browser fixture.');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\{AcademicTerm, ClassOffering, FacultyAssignment, FacultyAvailability, StudyLoad, StudyLoadItem, Subject, User};
use Illuminate\Support\Facades\{DB, Schema, Storage};

if (!app()->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(config('database.connections.sqlite.database')) !== $fixture.DIRECTORY_SEPARATOR.'database.sqlite'
    || realpath(storage_path()) !== $fixture.DIRECTORY_SEPARATOR.'storage' || config('mail.default') !== 'array') {
    throw new RuntimeException('Application isolation checks failed.');
}
$mode = $argv[1] ?? 'init';
$prepareTemplates = function () use ($fixture): array {
    $copied = [];
    $preserved = [];
    foreach (['expected.json'=>'expected.json', 'study-load.html'=>'source/study-load.html', 'study-load-two-page.html'=>'source/study-load-two-page.html'] as $template=>$relative) {
        $destination = $fixture.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $parent = dirname($destination);
        if (!is_dir($parent) && !mkdir($parent, 0777, true) && !is_dir($parent)) throw new RuntimeException('Could not prepare the private source directory.');
        if (realpath($parent) !== $parent || (file_exists($destination) && realpath($destination) !== $destination)) {
            throw new RuntimeException('Template destination must stay at its exact private fixture path.');
        }
        if (file_exists($destination)) {
            if (!is_file($destination)) throw new RuntimeException('Existing template destination is not a file.');
            $preserved[] = $relative;
            continue;
        }
        $bytes = file_get_contents(__DIR__.'/fixtures/'.$template);
        // Exclusive creation also prevents a concurrent run from overwriting edited input.
        $handle = @fopen($destination, 'x');
        if ($handle === false) {
            if (is_file($destination)) { $preserved[] = $relative; continue; }
            throw new RuntimeException('Could not create the missing private template.');
        }
        try {
            if (fwrite($handle, $bytes) !== strlen($bytes)) throw new RuntimeException('Private template copy was incomplete. Inspect it before continuing.');
        } finally { fclose($handle); }
        $copied[] = $relative;
    }
    return ['copied'=>$copied, 'preserved'=>$preserved];
};
if ($mode === 'templates') {
    echo json_encode($prepareTemplates(), JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
if ($mode === 'init') {
    if (Schema::hasTable('users') || is_file($fixture.'/fixture-state.json')) {
        throw new RuntimeException('Fixture already initialized; no reset is supported.');
    }
    $prepareTemplates();
    if (!is_file($root.'/database/migrations/2026_09_21_000050_add_enrollment_revision.php')
        || !class_exists(App\Services\AcademicEnrollmentService::class)
        || !Illuminate\Support\Facades\Route::has('admin.academic.import')) {
        throw new RuntimeException('Integrate the real OCR import implementation before preparing this fixture.');
    }
    if ($kernel->call('migrate', ['--force'=>true, '--no-interaction'=>true]) !== 0) {
        throw new RuntimeException('Fixture migration failed.');
    }
    if (!Schema::hasColumn('study_loads', 'enrollment_revision') || !Schema::hasTable('class_offering_meetings')) {
        throw new RuntimeException('Required actual schema is missing.');
    }
    app(Database\Seeders\ConsultaDemoSeeder::class)->run();
    $expected = json_decode(file_get_contents($fixture.'/expected.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($expected['fixture_only'] ?? false) !== true || $expected['port'] !== 8377) {
        throw new RuntimeException('Use the explicit synthetic expected data.');
    }
    $student = User::create([
        'name'=>$expected['fields']['student_name'], 'display_name'=>$expected['fields']['student_name'],
        'institutional_id'=>$expected['fields']['student_id'], 'email'=>$expected['student_email'],
        'password'=>'password123', 'role'=>User::ROLE_STUDENT, 'account_status'=>'active',
        'department_name'=>'College of Computer Studies',
    ]);
    $secondAdmin = User::create([
        'name'=>'Taylor Admin', 'display_name'=>'Taylor Admin', 'institutional_id'=>'ADM-8377',
        'email'=>'taylor.admin@consulta.test', 'password'=>'password123',
        'role'=>User::ROLE_ADMIN, 'account_status'=>'active',
    ]);
    $term = AcademicTerm::where('is_active', true)->sole();
    if ($term->academic_year !== $expected['fields']['school_year'] || $term->semester !== $expected['fields']['semester']) {
        throw new RuntimeException('Synthetic source term and actual fixture term must agree.');
    }
    // Existing seeded data stays available for independent privacy and history assertions.
    // Only its scheduling authority is disabled within this explicitly disposable fixture.
    ClassOffering::query()->update(['status'=>'inactive']);
    FacultyAvailability::query()->update(['is_active'=>false]);
    $offeringState = [];
    foreach ($expected['offerings'] as $row) {
        $subject = Subject::firstOrCreate(['subject_code'=>$row['subject_code']], [
            'subject_title'=>$row['subject_title'], 'units'=>$row['catalog_units'], 'is_active'=>true,
        ]);
        $offering = ClassOffering::create([
            'academic_term_id'=>$term->id, 'subject_id'=>$subject->id, 'edp_code'=>$row['edp_code'],
            'program_code'=>$expected['fields']['program'], 'section_code'=>$expected['fields']['section'],
            'day_of_week'=>$row['days'][0], 'start_time'=>$row['start_time'], 'end_time'=>$row['end_time'],
            'room_or_link'=>$row['room'], 'delivery_mode'=>'Face-to-face', 'status'=>'active', 'schedule_revision'=>1,
        ]);
        foreach ($row['days'] as $position=>$day) {
            $offering->meetings()->create([
                'position'=>$position+1, 'day_of_week'=>$day, 'start_time'=>$row['start_time'], 'end_time'=>$row['end_time'],
                'room_or_link'=>$row['room'], 'delivery_mode'=>'Face-to-face',
            ]);
        }
        $instructor = User::where('email', $row['instructor_email'])->firstOrFail();
        $assignment = FacultyAssignment::create([
            'class_offering_id'=>$offering->id, 'faculty_user_id'=>$instructor->id, 'assignment_type'=>'instructor', 'is_active'=>true,
        ]);
        $offeringState[$row['edp_code']] = [
            'id'=>$offering->id, 'subject_id'=>$subject->id, 'instructor_id'=>$instructor->id,
            'assignment_id'=>$assignment->id, 'initial_item_status'=>$row['initial_item_status'],
        ];
    }
    $load = StudyLoad::create([
        'student_user_id'=>$student->id, 'academic_term_id'=>$term->id,
        'program_code'=>$expected['fields']['program'], 'program_name'=>$expected['program_name'],
        'year_level'=>$expected['fields']['year_level'], 'section_code'=>$expected['fields']['section'],
        'enrollment_status'=>'officially_enrolled', 'source_reference'=>'TEST-OCR-8377-PRIOR',
        'verified_at'=>now(), 'enrollment_revision'=>1,
    ]);
    foreach ($offeringState as $edp=>$row) {
        if ($row['initial_item_status'] === null) continue;
        $item = StudyLoadItem::create([
            'study_load_id'=>$load->id, 'class_offering_id'=>$row['id'], 'enrollment_status'=>$row['initial_item_status'],
        ]);
        $offeringState[$edp]['initial_item_id'] = $item->id;
    }
    $facultyOwner = User::where('email', 'faculty@consulta.ai')->firstOrFail();
    $ownerDrafts = [
        'student'=>'ocr/study-load/'.$student->id.'/draft.json',
        'faculty'=>'ocr/teaching-load/'.$facultyOwner->id.'/draft.json',
    ];
    $draftHashes = [];
    foreach ($ownerDrafts as $key=>$relative) {
        $bytes = json_encode([
            'verified'=>false, 'reader'=>'tesseract', 'is_sample'=>false, 'review_confirmed'=>true,
            'fields'=>['student_name'=>'Private '.$key.' owner record', 'student_id'=>'00183770'],
            'subjects'=>[], 'raw_text'=>'Private synthetic owner draft; unrelated to Admin import.',
        ], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
        Storage::disk('local')->put($relative, $bytes);
        $draftHashes[$key] = hash('sha256', $bytes);
    }
    $state = [
        'port'=>8377, 'admin_email'=>'admin@consulta.ai', 'second_admin_email'=>$secondAdmin->email,
        'second_admin_id'=>$secondAdmin->id, 'student_email'=>$student->email, 'student_id'=>$student->id,
        'term_id'=>$term->id, 'study_load_id'=>$load->id, 'offerings'=>$offeringState,
        'owner_draft_paths'=>$ownerDrafts, 'owner_draft_hashes'=>$draftHashes,
    ];
    file_put_contents($fixture.'/fixture-state.json', json_encode($state, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['initialized'=>true, 'fixture_port'=>8377, 'source_rows'=>count($expected['subjects'])]).PHP_EOL;
    exit;
}
if (!in_array($mode, ['state','expire-preview','revoke-second-admin'], true) || !is_file($fixture.'/fixture-state.json')) {
    throw new RuntimeException('Unknown mode or uninitialized fixture.');
}
$state = json_decode(file_get_contents($fixture.'/fixture-state.json'), true, 512, JSON_THROW_ON_ERROR);
if ($mode === 'revoke-second-admin') {
    $account = User::whereKey($state['second_admin_id'])->where('email', 'taylor.admin@consulta.test')->where('role', User::ROLE_ADMIN)->sole();
    $account->update(['account_status'=>'inactive']);
    echo json_encode(['fixture_admin_deactivated'=>true]).PHP_EOL;
    exit;
}
if ($mode === 'expire-preview') {
    $tokenHash = $argv[2] ?? '';
    if (!preg_match('/\A[a-f0-9]{64}\z/', $tokenHash)) throw new RuntimeException('Supply the one expected preview token hash.');
    $sessionDirectory = realpath($fixture.'/storage/framework/sessions');
    if ($sessionDirectory !== $fixture.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'sessions') {
        throw new RuntimeException('Unexpected fixture session directory.');
    }
    $matches = [];
    foreach (new DirectoryIterator($sessionDirectory) as $entry) {
        if (!$entry->isFile() || !preg_match('/\A[A-Za-z0-9]{40}\z/', $entry->getFilename())) continue;
        if (config('session.serialization') !== 'json') throw new RuntimeException('This fixture expects the application JSON session format.');
        $session = json_decode(file_get_contents($entry->getPathname()), true, 512, JSON_THROW_ON_ERROR);
        $encrypted = $session['academic']['study_load_import'] ?? null;
        if (!is_string($encrypted)) continue;
        $stored = json_decode(Illuminate\Support\Facades\Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        if (($stored['token_hash'] ?? null) !== $tokenHash) continue;
        if (!in_array($stored['actor_id'] ?? null, [User::where('email','admin@consulta.ai')->value('id'), $state['second_admin_id']], true)
            || ($stored['preview']['student_id'] ?? null) !== $state['student_id']) throw new RuntimeException('Unexpected fixture preview owner.');
        $matches[] = [$entry->getPathname(), $session, $stored];
    }
    if (count($matches) !== 1) throw new RuntimeException('Exactly one fixture preview must match.');
    [$path, $session, $stored] = $matches[0];
    $stored['expires_at'] = now()->subSecond()->timestamp;
    $session['academic']['study_load_import'] = Illuminate\Support\Facades\Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR));
    file_put_contents($path, json_encode($session, JSON_THROW_ON_ERROR), LOCK_EX);
    echo json_encode(['fixture_preview_expired'=>true]).PHP_EOL;
    exit;
}
$output = [];
foreach (['academic_terms','subjects','class_offerings','class_offering_meetings','faculty_assignments','study_loads','study_load_items',
    'availability_slots','consultation_requests','consultation_cases','appointments','case_events','routing_decisions','ai_assessments','audit_logs'] as $table) {
    $output[$table] = DB::table($table)->orderBy('id')->get();
}
$output['owner_draft_hashes'] = [];
foreach ($state['owner_draft_paths'] as $key=>$relative) {
    $output['owner_draft_hashes'][$key] = Storage::disk('local')->exists($relative) ? hash('sha256', Storage::disk('local')->get($relative)) : null;
}
echo json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
