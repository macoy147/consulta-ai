<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, ClassOffering, Subject, User};
use App\Services\TrOcrReader;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReviewedStudyLoadDraftHttpTest extends TestCase
{
    private const PREVIEW_KEY = 'academic.study_load_import';
    private User $admin;
    private User $student;
    private ClassOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        config(['ocr.trocr.enabled' => false]);
        Storage::fake('local');
        Storage::fake('public');
        $this->admin = $this->user('admin', 'ADM-DRAFT', 'Registrar Example');
        $this->student = $this->user('student', '00123456', 'Example, Morgan A.');
        $faculty = $this->user('faculty', 'FAC-DRAFT', 'Avery Example');
        $term = AcademicTerm::create(['term_name' => 'Current test term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $subject = Subject::create(['subject_code' => 'IT-TEST 4', 'subject_title' => 'Fictional test course',
            'units' => 3, 'is_active' => true]);
        $this->offering = ClassOffering::create(['academic_term_id' => $term->id, 'subject_id' => $subject->id,
            'edp_code' => '00123', 'status' => 'active', 'day_of_week' => 'Monday', 'start_time' => '13:30:00',
            'end_time' => '14:30:00', 'room_or_link' => 'Example room', 'delivery_mode' => 'Face-to-face', 'schedule_revision' => 1]);
        foreach (['Monday', 'Wednesday', 'Friday'] as $index => $day) {
            $this->offering->meetings()->create(['position' => $index + 1, 'day_of_week' => $day,
                'start_time' => '13:30:00', 'end_time' => '14:30:00', 'room_or_link' => 'Example room', 'delivery_mode' => 'Face-to-face']);
        }
        $this->offering->facultyAssignments()->create(['faculty_user_id' => $faculty->id,
            'assignment_type' => 'instructor', 'is_active' => true]);
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $this->actingAs($this->admin);
    }

    private function user(string $role, string $id, string $name): User
    {
        return User::create(['name' => $name, 'email' => strtolower($id).'@example.test', 'institutional_id' => $id,
            'password' => 'password123', 'role' => $role, 'account_status' => 'active', 'email_verified_at' => now()]);
    }

    private function draft(): array
    {
        return [
            'fields' => ['student_name' => $this->student->name, 'student_id' => '00123456', 'program' => 'BSIT',
                'year_level' => '4', 'section' => 'A', 'semester' => '1st Semester', 'school_year' => '2026-2027',
                'enrollment_status' => 'OFFICIALLY ENROLLED'],
            'subjects' => [['edp_code' => '00123', 'subject_code' => 'IT-TEST 4', 'type' => '', 'units' => '3',
                'days' => 'MWF', 'time' => '1:30 PM - 2:30 PM', 'room' => 'Example room']],
            'raw_text' => "Student Name: Example, Morgan A.\nStudent ID: 00123456\nProgram: BSIT\n"
                ."Semester: 1st Semester\nSchool Year: 2026-2027\n00123 IT-TEST 4 3 MWF 1:30 PM - 2:30 PM Example room",
            'reader' => 'tesseract', 'is_sample' => false, 'truncated' => false, 'verified' => false,
            'status' => 'unverified_review_draft', 'exported_at' => '2026-09-21T00:00:00.000Z',
        ];
    }

    private function upload(?array $draft = null): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('admin.academic.import.draft'), [
            'draft' => UploadedFile::fake()->createWithContent('reviewed-study-load.json', json_encode($draft ?? $this->draft(), JSON_THROW_ON_ERROR)),
        ], ['Accept' => 'application/json']);
    }

    private function previewPayload(?array $draft = null): array
    {
        $draft ??= $this->draft();
        return ['student_user_id' => $this->student->id, 'fields' => $draft['fields'], 'subjects' => $draft['subjects'],
            'raw_text' => $draft['raw_text'], 'reader' => $draft['reader'], 'is_sample' => $draft['is_sample'],
            'truncated' => $draft['truncated'], 'review_confirmed' => true];
    }

    private function readyToken(): string
    {
        return $this->postJson(route('admin.academic.import.preview'), $this->previewPayload())
            ->assertOk()->assertJsonPath('ready', true)->json('preview_token');
    }

    private function assertRevoked(string $token): void
    {
        $this->assertNull(session(self::PREVIEW_KEY));
        $this->postJson(route('admin.academic.import.commit'), ['preview_token' => $token,
            'program_name' => 'Fictional information technology program', 'source_reference' => 'Fictional source reference',
            'verified' => true, 'restore_dropped_offering_ids' => []])->assertStatus(409);
        $this->assertDatabaseCount('study_loads', 0);
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'student_profiles', 'staff_profiles', 'subjects', 'academic_terms', 'class_offerings',
            'class_offering_meetings', 'faculty_assignments', 'study_loads', 'study_load_items', 'consultation_requests',
            'consultation_cases', 'appointments', 'case_events', 'system_notifications', 'audit_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($record) => (array) $record)->all();
        }
        return $snapshot;
    }

    public function test_admin_loads_corrected_values_without_reading_private_drafts_running_ocr_or_persisting_records(): void
    {
        $privatePath = 'ocr/study-load/'.$this->student->id.'/draft.json';
        Storage::disk('local')->put($privatePath, 'PRIVATE-OWNER-DRAFT-MARKER');
        $before = $this->snapshot();
        $this->mock(TrOcrReader::class, fn ($mock) => $mock->shouldNotReceive('read'));
        $draft = $this->draft();
        $draft['subjects'][0]['subject_code'] = 'LIT 11';
        $response = $this->upload($draft)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('draft.fields.student_id', '00123456')->assertJsonPath('draft.subjects.0.edp_code', '00123')
            ->assertJsonPath('draft.subjects.0.subject_code', 'LIT 11')->assertJsonPath('draft.verified', false)
            ->assertJsonPath('draft.status', 'unverified_review_draft')->assertJsonPath('draft.truncated', false)
            ->assertJsonMissingPath('preview_token')->assertJsonMissingPath('draft.student_user_id')
            ->assertDontSee('PRIVATE-OWNER-DRAFT-MARKER');
        $this->assertSame($draft['fields'], $response->json('draft.fields'));
        $this->assertSame($draft['raw_text'], $response->json('draft.raw_text'));
        $this->assertNull(session(self::PREVIEW_KEY));
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([$privatePath], Storage::disk('local')->allFiles());
        $this->assertSame('PRIVATE-OWNER-DRAFT-MARKER', Storage::disk('local')->get($privatePath));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_loading_another_draft_revokes_the_previous_ready_preview(): void
    {
        $token = $this->readyToken();
        $before = $this->snapshot();
        $this->upload()->assertOk();
        $this->assertRevoked($token);
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('invalidUploads')]
    public function test_rejected_uploads_also_revoke_prior_approval_without_record_changes(string $kind): void
    {
        $token = $this->readyToken();
        $before = $this->snapshot();
        $draft = $this->draft();
        $extra = [];
        if ($kind === 'verified') $draft['verified'] = true;
        if ($kind === 'teaching') $draft['document_type'] = 'teaching_load';
        if ($kind === 'student') $extra['student_user_id'] = $this->student->id;
        if ($kind === 'path') $extra['draft_path'] = 'ocr/study-load/'.$this->student->id.'/draft.json';
        $contents = match ($kind) {
            'malformed' => '{"fields":',
            'oversized' => str_repeat('x', 262145),
            default => json_encode($draft, JSON_THROW_ON_ERROR),
        };
        $payload = $kind === 'missing' ? [] : ['draft' => UploadedFile::fake()->createWithContent('reviewed.json', $contents)];
        $this->post(route('admin.academic.import.draft'), $payload + $extra, ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissingPath('draft');
        $this->assertRevoked($token);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public static function invalidUploads(): array
    {
        return array_map(fn ($kind) => [$kind], ['verified', 'teaching', 'student', 'path', 'malformed', 'oversized', 'missing']);
    }

    #[DataProvider('unauthorizedActors')]
    public function test_upload_requires_an_active_admin(string $role): void
    {
        if ($role === 'guest') {
            auth()->logout();
            $this->flushSession();
        } elseif ($role === 'inactive') {
            $this->admin->update(['account_status' => 'inactive']);
            $this->actingAs($this->admin->fresh());
        } else {
            $this->actingAs($this->user($role, 'OTHER-'.$role, 'Other Example'));
        }
        $before = $this->snapshot();
        $response = $this->upload();
        if (in_array($role, ['guest', 'inactive'], true)) $response->assertRedirect(route('login'));
        else $response->assertForbidden();
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseCount('study_loads', 0);
    }

    public static function unauthorizedActors(): array
    {
        return array_map(fn ($role) => [$role], ['guest', 'student', 'faculty', 'dean', 'guidance_sao', 'inactive']);
    }

    #[DataProvider('revokedAdmins')]
    public function test_cached_admin_identity_cannot_load_after_authority_is_revoked(string $change): void
    {
        // Keep the authenticated model cached while changing the authoritative row.
        DB::table('users')->where('id', $this->admin->id)->update(match ($change) {
            'role' => ['role' => 'student'],
            'inactive' => ['account_status' => 'inactive'],
            'deleted' => ['deleted_at' => now()],
        });
        $before = $this->snapshot();
        $this->upload()->assertForbidden()->assertDontSee($this->student->name);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public static function revokedAdmins(): array
    {
        return [['role'], ['inactive'], ['deleted']];
    }

    public function test_pending_email_admin_cannot_use_the_bridge_when_verification_is_required(): void
    {
        config(['authentication.require_verified_email' => true]);
        $this->admin->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->admin->fresh());
        $this->upload()->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_loaded_values_require_a_new_review_and_explicit_matching_account_before_preview(): void
    {
        $before = $this->snapshot();
        $draft = $this->upload()->assertOk()->json('draft');
        $payload = $this->previewPayload($draft);
        $payload['review_confirmed'] = false;
        $this->postJson(route('admin.academic.import.preview'), $payload)->assertUnprocessable();
        $this->assertNull(session(self::PREVIEW_KEY));
        $payload['review_confirmed'] = true;
        $payload['student_user_id'] = $this->admin->id;
        $this->postJson(route('admin.academic.import.preview'), $payload)
            ->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        $payload['student_user_id'] = $this->student->id;
        $this->postJson(route('admin.academic.import.preview'), $payload)->assertOk()->assertJsonPath('ready', true)
            ->assertJsonPath('class_offering_ids', [$this->offering->id])->assertJsonStructure(['preview_token']);
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseCount('study_loads', 0);
    }

    #[DataProvider('restrictedDrafts')]
    public function test_loaded_sample_and_truncated_drafts_cannot_be_promoted_to_a_ready_import(string $kind): void
    {
        $draft = $this->draft();
        if ($kind === 'sample') $draft['raw_text'] .= "\nFICTIONAL SAMPLE";
        else $draft['truncated'] = true;
        $loaded = $this->upload($draft)->assertOk()->assertJsonPath('draft.'.($kind === 'sample' ? 'is_sample' : 'truncated'), true)->json('draft');
        $this->postJson(route('admin.academic.import.preview'), $this->previewPayload($loaded))
            ->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        $this->assertNull(session(self::PREVIEW_KEY));
        $this->assertDatabaseCount('study_loads', 0);
    }

    public static function restrictedDrafts(): array
    {
        return [['sample'], ['truncated']];
    }
}
