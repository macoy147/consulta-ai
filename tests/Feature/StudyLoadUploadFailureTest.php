<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, StudyLoad, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudyLoadUploadFailureTest extends TestCase
{
    private User $student;
    private string $draftBytes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->travelTo(\Carbon\Carbon::parse('2026-10-21 04:00:00', 'UTC'));
        Storage::fake('local');
        Storage::fake('public');
        $this->student = User::create(['name' => 'Example, Morgan A.', 'email' => 'upload-check@example.test',
            'institutional_id' => '00123456', 'password' => 'password123', 'role' => 'student',
            'account_status' => 'active', 'email_verified_at' => now()]);
        AcademicTerm::create(['term_name' => 'Upload test term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->draftBytes = json_encode([
            'fields' => ['student_name' => $this->student->name, 'student_id' => $this->student->institutional_id,
                'program' => 'BSIT', 'year_level' => '4', 'section' => 'A', 'semester' => '1st Semester',
                'school_year' => '2026-2027', 'enrollment_status' => 'OFFICIALLY ENROLLED'],
            'subjects' => [['edp_code' => '00123', 'subject_code' => 'IT-TEST 4', 'type' => '', 'units' => '3',
                'days' => 'MWF', 'time' => '1:30 PM - 2:30 PM', 'room' => 'Example room']],
            'raw_text' => "Student Name: Example, Morgan A.\nStudent ID: 00123456\nProgram: BSIT\n"
                ."Semester: 1st Semester\nSchool Year: 2026-2027\n00123 IT-TEST 4 3 MWF 1:30 PM - 2:30 PM Example room",
            'reader' => 'tesseract', 'is_sample' => false, 'truncated' => false, 'verified' => false,
            'saved_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR);
        Storage::disk('local')->put($this->draftPath(), $this->draftBytes);
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40))->actingAs($this->student);
    }

    private function draftPath(): string { return 'ocr/study-load/'.$this->student->id.'/draft.json'; }

    private function input(): array
    {
        return ['draft_revision' => hash('sha256', $this->draftBytes), 'review_confirmed' => true];
    }

    private function assertNothingSubmitted(): void
    {
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame([$this->draftPath()], Storage::disk('local')->allFiles());
        $this->assertSame($this->draftBytes, Storage::disk('local')->get($this->draftPath()));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function failedUploads(): array
    {
        return [
            'server-size-limit' => [UPLOAD_ERR_INI_SIZE, 'The document exceeds the server upload limit. Choose a smaller file or contact the administrator.'],
            'form-size-limit' => [UPLOAD_ERR_FORM_SIZE, 'The document exceeds the server upload limit. Choose a smaller file or contact the administrator.'],
            'interrupted-transfer' => [UPLOAD_ERR_PARTIAL, 'The document upload was interrupted. Select the file again and retry.'],
            'missing-temporary-directory' => [UPLOAD_ERR_NO_TMP_DIR, 'Temporary upload storage is unavailable. Please try again or contact the administrator.'],
            'temporary-write-failure' => [UPLOAD_ERR_CANT_WRITE, 'Temporary upload storage is unavailable. Please try again or contact the administrator.'],
            'server-extension' => [UPLOAD_ERR_EXTENSION, 'The server blocked this document upload. Contact the administrator.'],
            'unknown-error' => [13, 'The document could not be uploaded. Select the file again and retry.'],
        ];
    }

    #[DataProvider('failedUploads')]
    public function test_failed_upload_has_actionable_error_without_changing_saved_draft_or_records(int $error, string $expected): void
    {
        $file = new UploadedFile('', 'private-student-name.pdf', 'application/pdf', $error, true);
        $response = $this->from(route('student.study-load'))->post(route('student.study-load.submissions.store'),
            $this->input() + ['document' => $file]);
        $response->assertRedirect(route('student.study-load'))->assertSessionHasErrors('document');
        $message = session('errors')->first('document');
        $this->assertSame($expected, $message);
        $this->assertStringNotContainsString('private-student-name', $message);
        $this->assertStringNotContainsString(base_path(), $message);
        $this->assertStringNotContainsString(sys_get_temp_dir(), $message);
        $this->assertNothingSubmitted();
    }

    public function test_no_selected_file_keeps_the_draft_and_reports_document_validation(): void
    {
        $this->from(route('student.study-load'))->post(route('student.study-load.submissions.store'), $this->input())
            ->assertRedirect(route('student.study-load'))->assertSessionHasErrors(['document' => 'Choose the original study-load document.']);
        $this->assertNothingSubmitted();
    }

    public static function acceptedSizes(): array { return [['over-default-limit', 2097153], ['application-limit', 8388608]]; }

    #[DataProvider('acceptedSizes')]
    public function test_valid_pdf_larger_than_default_php_limit_is_accepted_at_application_boundary(string $label, int $size): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/samples/study-load-two-pages.pdf'));
        $this->assertIsString($bytes);
        $bytes = str_pad($bytes, $size, ' ');
        $this->assertSame($size, strlen($bytes));
        $file = UploadedFile::fake()->createWithContent($label.'.pdf', $bytes);
        $this->from(route('student.study-load'))->post(route('student.study-load.submissions.store'),
            $this->input() + ['document' => $file])->assertRedirect(route('student.study-load'))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('study_loads', 1);
        $load = StudyLoad::sole();
        $this->assertSame('pending', $load->submission_status);
        $this->assertNull($load->verified_at);
        $document = $load->verification_submission['document'];
        $this->assertSame($size, $document['size']);
        $this->assertSame(hash('sha256', $bytes), $document['sha256']);
        $this->assertSame($bytes, Storage::disk('local')->get($document['path']));
        $this->assertSame($this->draftBytes, Storage::disk('local')->get($this->draftPath()));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_document_one_byte_above_application_limit_is_rejected_without_record_or_file_writes(): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/samples/study-load-two-pages.pdf'));
        $this->assertIsString($bytes);
        $file = UploadedFile::fake()->createWithContent('too-large.pdf', str_pad($bytes, 8388609, ' '));
        $this->from(route('student.study-load'))->post(route('student.study-load.submissions.store'),
            $this->input() + ['document' => $file])->assertRedirect(route('student.study-load'))->assertSessionHasErrors(['document' => 'Choose a document no larger than 8 MB.']);
        $this->assertNothingSubmitted();
    }

    public function test_plain_serve_command_uses_project_upload_settings_without_losing_address_or_reload_options(): void
    {
        $command = app(\Illuminate\Contracts\Console\Kernel::class)->all()['serve'];
        $this->assertInstanceOf(\App\Console\Commands\ServeApplication::class, $command);
        $input = new \Symfony\Component\Console\Input\ArrayInput([
            '--host' => '127.0.0.1', '--port' => '8123', '--no-reload' => true, '--tries' => 1,
        ], $command->getDefinition());
        $command->setInput($input);
        $originalStorage = app()->storagePath();
        $isolatedStorage = Storage::disk('local')->path('serve-runtime');
        app()->useStoragePath($isolatedStorage);
        try {
            $method = new \ReflectionMethod($command, 'serverCommand');
            $arguments = $method->invoke($command);
            $this->assertContains('upload_max_filesize=8M', $arguments);
            $this->assertContains('post_max_size=10M', $arguments);
            $this->assertContains('127.0.0.1:8123', $arguments);
            $this->assertContains('-S', $arguments);
            $this->assertTrue($command->option('no-reload'));
            $this->assertSame(1, $command->option('tries'));
            $settings = array_values(array_filter($arguments, fn ($argument) => str_starts_with($argument, 'upload_tmp_dir=')));
            $this->assertCount(1, $settings);
            $directory = substr($settings[0], strlen('upload_tmp_dir='));
            $this->assertSame(str_replace('\\', '/', $isolatedStorage.'/app/private/php-uploads'), str_replace('\\', '/', $directory));
            $this->assertDirectoryExists($directory);
            $this->assertTrue(is_writable($directory));
            $this->assertSame($arguments, $method->invoke($command));
        } finally {
            app()->useStoragePath($originalStorage);
        }
    }
}
