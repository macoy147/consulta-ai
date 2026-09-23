<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AuditLog, ClassOffering, ConcernCategory, ConsultationRequest, StudyLoad, Subject, User};
use App\Services\{AuditService, TrOcrReader};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Crypt, DB, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class StudyLoadImportHttpTest extends TestCase
{
    use RefreshDatabase;

    private const PREVIEW_KEY = 'academic.study_load_import';
    private User $admin;
    private User $student;
    private User $faculty;
    private AcademicTerm $term;
    private ClassOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        config(['ocr.trocr.enabled' => false]);
        Storage::fake('local'); Storage::fake('public');
        $this->admin = $this->user('admin', 'ADM-IMPORT', 'Registrar Example');
        $this->student = $this->user('student', '00123456', 'Example, Morgan A.');
        $this->faculty = $this->user('faculty', 'FAC-IMPORT', 'Avery Example');
        $this->term = AcademicTerm::create(['term_name' => 'Current test term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->offering = $this->offering('00123');
        ConcernCategory::create(['category_code' => 'subject_consultation', 'category_name' => 'Subject consultation', 'default_priority' => 'Normal', 'is_active' => true]);
        // The preview intentionally binds a real browser session; JSON tests must send its cookie.
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
        $this->actingAs($this->admin);
    }

    private function user(string $role, string $id, string $name): User
    {
        return User::create(['name' => $name, 'email' => strtolower($id).'@example.test', 'institutional_id' => $id,
            'password' => 'password123', 'role' => $role, 'account_status' => 'active']);
    }

    private function offering(string $edp): ClassOffering
    {
        $subject = Subject::firstOrCreate(['subject_code' => 'IT-TEST 4'], ['subject_title' => 'Fictional test course', 'units' => 3, 'is_active' => true]);
        $offering = ClassOffering::create(['academic_term_id' => $this->term->id, 'subject_id' => $subject->id, 'edp_code' => $edp,
            'status' => 'active', 'day_of_week' => 'Monday', 'start_time' => '13:30:00', 'end_time' => '14:30:00',
            'room_or_link' => 'Example room', 'delivery_mode' => 'Face-to-face', 'schedule_revision' => 1]);
        foreach (['Monday', 'Wednesday', 'Friday'] as $index => $day) {
            $offering->meetings()->create(['position' => $index + 1, 'day_of_week' => $day, 'start_time' => '13:30:00',
                'end_time' => '14:30:00', 'room_or_link' => 'Example room', 'delivery_mode' => 'Face-to-face']);
        }
        $offering->facultyAssignments()->create(['faculty_user_id' => $this->faculty->id, 'assignment_type' => 'instructor', 'is_active' => true]);
        return $offering;
    }

    private function payload(array $fields = [], array $row = []): array
    {
        return ['student_user_id' => $this->student->id, 'fields' => array_replace(['student_name' => $this->student->name,
            'student_id' => '00123456', 'program' => 'BSIT', 'year_level' => '4', 'section' => 'A', 'semester' => '1st Semester',
            'school_year' => '2026-2027', 'enrollment_status' => 'OFFICIALLY ENROLLED'], $fields),
            'subjects' => [array_replace(['edp_code' => '00123', 'subject_code' => 'IT-TEST 4', 'type' => '', 'units' => '3',
                'days' => 'MWF', 'time' => '1:30 PM - 2:30 PM', 'room' => 'Example room'], $row)],
            'is_sample' => false, 'truncated' => false, 'review_confirmed' => true];
    }

    private function ready(?array $payload = null): array
    {
        return $this->postJson(route('admin.academic.import.preview'), $payload ?? $this->payload())
            ->assertOk()->assertJsonPath('ready', true)->assertJsonStructure(['preview_token', 'expires_at'])->json();
    }

    private function commitPayload(string $token, array $changes = []): array
    {
        return array_replace(['preview_token' => $token, 'program_name' => 'Fictional information technology program',
            'source_reference' => 'Registrar reference PRIVATE-SOURCE-001', 'verified' => true, 'restore_dropped_offering_ids' => []], $changes);
    }

    private function commit(string $token, array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('admin.academic.import.commit'), $this->commitPayload($token, $changes));
    }

    private function enrollment(): StudyLoad
    {
        return StudyLoad::create(['student_user_id' => $this->student->id, 'academic_term_id' => $this->term->id,
            'program_code' => 'BSIT', 'program_name' => 'Fictional program', 'year_level' => '4', 'section_code' => 'A',
            'enrollment_status' => 'officially_enrolled', 'verified_at' => now(), 'source_reference' => 'Existing fictional source', 'enrollment_revision' => 1]);
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'student_profiles', 'staff_profiles', 'subjects', 'academic_terms', 'class_offerings', 'class_offering_meetings',
            'faculty_assignments', 'study_loads', 'study_load_items', 'consultation_requests', 'consultation_cases', 'appointments',
            'case_events', 'system_notifications', 'audit_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($record) => (array) $record)->all();
        }
        return $snapshot;
    }

    private function freshActor(User $user): void
    {
        $this->flushSession();
        $this->app['session']->regenerate();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->actingAs($user);
    }

    public function test_index_and_every_action_require_an_active_admin(): void
    {
        $this->get(route('admin.academic.import'))->assertOk()->assertSee('Import a study load')->assertViewHas('draft', null)
            ->assertHeader('Cache-Control', 'no-store, private');
        auth()->logout(); $this->flushSession();
        $this->get(route('admin.academic.import'))->assertRedirect(route('login'));
        foreach (['parse', 'recognize', 'preview', 'commit', 'cancel'] as $action) $this->postJson(route('admin.academic.import.'.$action), [])->assertRedirect(route('login'));
        foreach (['student', 'faculty', 'dean', 'guidance_sao'] as $role) {
            $this->freshActor($this->user($role, 'ROLE-'.$role, 'Example '.$role));
            $this->get(route('admin.academic.import'))->assertForbidden();
            foreach (['parse', 'recognize', 'preview', 'commit', 'cancel'] as $action) $this->postJson(route('admin.academic.import.'.$action), [])->assertForbidden();
        }
        $this->admin->update(['account_status' => 'inactive']);
        $this->freshActor($this->admin->fresh());
        $this->get(route('admin.academic.import'))->assertRedirect(route('login'));
        $this->actingAs($this->admin->fresh())->postJson(route('admin.academic.import.preview'), $this->payload())->assertRedirect(route('login'));
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_parse_recognize_match_and_cancel_do_not_write_academic_records(): void
    {
        $before = $this->snapshot();
        $raw = "Student Name: Example, Morgan A.\nStudent ID: 00123456\nSemester: 1st Semester\nSchool Year: 2026-2027\nProgram: BSIT";
        $this->postJson(route('admin.academic.import.parse'), ['raw_text' => $raw])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->mock(TrOcrReader::class, function ($mock) use ($raw) {
            $mock->shouldReceive('read')->once()->andReturn(['engine' => 'trocr', 'text' => $raw]);
        });
        $this->post(route('admin.academic.import.recognize'), ['image' => UploadedFile::fake()->image('fictional-load.png', 80, 80)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('engine', 'trocr')->assertHeader('Cache-Control', 'no-store, private');
        $preview = $this->ready();
        $this->assertSame([$this->offering->id], $preview['class_offering_ids']);
        $this->postJson(route('admin.academic.import.cancel'), [])->assertOk()->assertJsonPath('cancelled', true);
        $this->assertSame($before, $this->snapshot());
        $this->assertNull(session(self::PREVIEW_KEY));
        $this->assertSame([], Storage::disk('local')->allFiles('ocr'));
    }

    public function test_invalid_structures_private_paths_and_oversized_input_cannot_read_owner_files(): void
    {
        $path = 'ocr/study-load/'.$this->student->id.'/draft.json';
        Storage::disk('local')->put($path, 'PRIVATE-OWNER-MARKER');
        $before = $this->snapshot();
        foreach ([['fields' => 'invalid'], ['subjects' => 'invalid'], ['subjects' => []], ['raw_text' => str_repeat('x', 40001)],
            ['path' => $path], ['draft_path' => '../'.$path], ['student_user_id' => 999999], ['verified' => true]] as $change) {
            $this->postJson(route('admin.academic.import.preview'), array_replace($this->payload(), $change))->assertUnprocessable();
        }
        $this->postJson(route('admin.academic.import.parse'), ['raw_text' => $path])->assertOk()->assertDontSee('PRIVATE-OWNER-MARKER');
        $this->postJson(route('admin.academic.import.parse'), ['raw_text' => str_repeat('x', 40001)])->assertUnprocessable();
        $this->postJson(route('admin.academic.import.recognize'), ['image' => Storage::disk('local')->path($path)])->assertUnprocessable();
        $this->assertSame('PRIVATE-OWNER-MARKER', Storage::disk('local')->get($path));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_unmatched_duplicate_truncated_unreviewed_and_sample_rows_never_mint_a_commit_token(): void
    {
        $before = $this->snapshot();
        foreach ([['days' => 'Monday'], ['subject_code' => 'WRONG'], ['edp_code' => '99999']] as $row) {
            $this->postJson(route('admin.academic.import.preview'), $this->payload([], $row))->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        }
        foreach (['truncated', 'is_sample'] as $flag) {
            $payload = $this->payload(); $payload[$flag] = true;
            $this->postJson(route('admin.academic.import.preview'), $payload)->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        }
        $payload = $this->payload(); $payload['subjects'][] = $payload['subjects'][0];
        $this->postJson(route('admin.academic.import.preview'), $payload)->assertOk()->assertJsonPath('ready', false)
            ->assertJsonPath('rows.0.status', 'duplicate')->assertJsonPath('rows.1.status', 'duplicate');
        $payload = $this->payload(); $payload['review_confirmed'] = false;
        $this->postJson(route('admin.academic.import.preview'), $payload)->assertUnprocessable();
        $this->assertNull(session(self::PREVIEW_KEY));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_known_sample_text_cannot_bypass_sample_gate_with_a_false_client_flag(): void
    {
        $payload = $this->payload(); $payload['raw_text'] = 'FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD';
        $this->postJson(route('admin.academic.import.preview'), $payload)->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_known_truncation_in_supplied_text_blocks_even_with_false_client_flag(): void
    {
        $payload = $this->payload();
        $payload['raw_text'] = "Student Name: Example, Morgan A.\nStudent ID: 00123456\n";
        for ($i = 0; $i < 41; $i++) $payload['raw_text'] .= 'EDP-'.(100 + $i)." IT101 LEC 3 MWF 13:30-14:30 R-1\n";
        $this->postJson(route('admin.academic.import.preview'), $payload)->assertOk()->assertJsonPath('ready', false)
            ->assertJsonMissingPath('preview_token')->assertJsonFragment(['Review every source row before matching this document.']);
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertNull(session(self::PREVIEW_KEY));
    }

    public function test_private_preview_state_is_encrypted_bounded_and_omits_original_text_and_fingerprint_from_response(): void
    {
        $payload = $this->payload(); $payload['raw_text'] = 'PRIVATE-ORIGINAL-OCR-TEXT-MARKER';
        $response = $this->postJson(route('admin.academic.import.preview'), $payload)->assertOk()->assertJsonPath('ready', true)
            ->assertJsonMissingPath('input')->assertJsonMissingPath('fingerprint')->assertHeader('Cache-Control', 'no-store, private');
        $encrypted = session(self::PREVIEW_KEY);
        $this->assertIsString($encrypted);
        $this->assertStringNotContainsString($this->student->name, $encrypted);
        $plain = Crypt::decryptString($encrypted);
        $this->assertStringNotContainsString('PRIVATE-ORIGINAL-OCR-TEXT-MARKER', $plain);
        $stored = json_decode($plain, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('00123456', $stored['preview']['input']['fields']['student_id']);
        $this->assertSame($this->admin->id, $stored['actor_id']);
        $this->assertSame(hash('sha256', $response->json('preview_token')), $stored['token_hash']);
        $this->assertSame(now()->addMinutes(15)->timestamp, $stored['expires_at']);
        $this->assertArrayNotHasKey('raw_text', $stored['preview']['input']);
        $this->assertStringNotContainsString('PRIVATE-ORIGINAL-OCR-TEXT-MARKER', json_encode(session()->all()));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_token_is_bound_to_actor_even_when_session_state_is_copied(): void
    {
        $preview = $this->ready();
        $other = $this->user('admin', 'ADM-OTHER', 'Other Registrar');
        $before = $this->snapshot();
        $this->actingAs($other)->withSession(['password_hash_web' => $other->password]);
        session()->save();
        $this->commit($preview['preview_token'])->assertStatus(409);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_token_is_bound_to_original_session_and_corrupted_state_fails_closed(): void
    {
        $preview = $this->ready();
        session()->migrate();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready();
        session()->put(self::PREVIEW_KEY, 'corrupt-encrypted-state');
        session()->save();
        $this->commit($preview['preview_token'])->assertStatus(409);
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_expired_cancelled_and_superseded_tokens_cannot_commit(): void
    {
        $preview = $this->ready(); $this->travel(15)->minutes();
        $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready();
        $this->postJson(route('admin.academic.import.cancel'), [])->assertOk();
        $this->commit($preview['preview_token'])->assertStatus(409);
        $old = $this->ready(); $new = $this->ready();
        $this->assertNotSame($old['preview_token'], $new['preview_token']);
        $this->commit($old['preview_token'])->assertStatus(409);
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_failed_new_preview_invalidates_previous_ready_review(): void
    {
        $preview = $this->ready();
        $this->postJson(route('admin.academic.import.preview'), $this->payload([], ['edp_code' => '99999']))->assertOk()->assertJsonPath('ready', false);
        $this->commit($preview['preview_token'])->assertStatus(409);
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_changed_offering_instructor_term_and_enrollment_require_fresh_preview(): void
    {
        $changes = [
            fn () => $this->offering->increment('schedule_revision'),
            fn () => $this->faculty->update(['name' => 'Changed Example instructor']),
            fn () => $this->term->update(['end_date' => '2026-12-30']),
            fn () => $this->enrollment(),
        ];
        foreach ($changes as $change) {
            $preview = $this->ready(); $change(); $before = $this->snapshot();
            $this->commit($preview['preview_token'])->assertStatus(409);
            $this->assertSame($before, $this->snapshot());
            $this->assertNull(session(self::PREVIEW_KEY));
        }
    }

    public function test_changed_instructor_assignment_is_not_silently_substituted(): void
    {
        $preview = $this->ready();
        $other = $this->user('faculty', 'FAC-OTHER', 'Other Example instructor');
        $this->offering->facultyAssignments()->update(['is_active' => false]);
        $this->offering->facultyAssignments()->create(['faculty_user_id' => $other->id, 'assignment_type' => 'instructor', 'is_active' => true]);
        $this->commit($preview['preview_token'])->assertStatus(409);
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_revoked_admin_permissions_cannot_commit_existing_token(): void
    {
        $preview = $this->ready();
        $this->admin->update(['role' => 'faculty']);
        $this->actingAs($this->admin->fresh());
        $this->commit($preview['preview_token'])->assertForbidden();
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_deactivated_admin_token_cannot_bypass_active_account_boundary(): void
    {
        $preview = $this->ready();
        $this->admin->update(['account_status' => 'inactive']);
        $this->actingAs($this->admin->fresh());
        $this->commit($preview['preview_token'])->assertRedirect(route('login'));
        $this->assertNull(session(self::PREVIEW_KEY));
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_source_attestation_and_strict_commit_fields_are_required_without_writes(): void
    {
        $preview = $this->ready();
        foreach ([['source_reference' => ''], ['program_name' => ''], ['verified' => false], ['preview_token' => 'short'],
            ['class_offering_ids' => [$this->offering->id]], ['student_user_id' => $this->student->id], ['source_reference' => str_repeat('x', 256)]] as $change) {
            $this->commit($preview['preview_token'], $change)->assertUnprocessable();
        }
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->commit($preview['preview_token'])->assertOk();
    }

    public function test_new_save_is_verified_once_audited_minimally_and_replay_has_no_side_effects(): void
    {
        $preview = $this->ready();
        $response = $this->commit($preview['preview_token'])->assertOk()->assertJsonStructure(['enrollment_id', 'redirect_url']);
        $load = StudyLoad::findOrFail($response->json('enrollment_id'));
        $this->assertSame($this->student->id, $load->student_user_id);
        $this->assertSame('00123456', $load->student->institutional_id);
        $this->assertSame('officially_enrolled', $load->enrollment_status);
        $this->assertNotNull($load->verified_at);
        $this->assertSame(1, $load->enrollment_revision);
        $this->assertSame($this->offering->id, $load->items()->sole()->class_offering_id);
        $audit = AuditLog::sole();
        $this->assertSame('academic.enrollment_verified', $audit->action);
        $this->assertSame($this->admin->id, $audit->actor_user_id);
        $this->assertSame('ocr_review', $audit->facts['source_kind']);
        $this->assertStringNotContainsString('PRIVATE-SOURCE', $audit->toJson());
        $this->assertStringNotContainsString($this->student->name, $audit->toJson());
        $this->assertNull(session(self::PREVIEW_KEY));
        $before = $this->snapshot();
        $this->commit($preview['preview_token'])->assertStatus(409);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_existing_merge_preserves_omitted_item_ids_and_restores_only_after_explicit_choice(): void
    {
        $load = $this->enrollment();
        $omitted = $this->offering('00124');
        $omittedItem = $load->items()->create(['class_offering_id' => $omitted->id, 'enrollment_status' => 'enrolled']);
        $dropped = $load->items()->create(['class_offering_id' => $this->offering->id, 'enrollment_status' => 'dropped']);
        $preview = $this->ready();
        $this->assertSame([$omitted->id], $preview['preserved_omission_ids']);
        $this->assertSame([$this->offering->id], $preview['restore_required_ids']);
        $before = $this->snapshot();
        $this->commit($preview['preview_token'])->assertUnprocessable()->assertJsonValidationErrors('restore_dropped_offering_ids');
        $this->assertSame($before, $this->snapshot());
        $this->commit($preview['preview_token'], ['restore_dropped_offering_ids' => [$omitted->id]])->assertUnprocessable();
        $this->commit($preview['preview_token'], ['restore_dropped_offering_ids' => [$this->offering->id]])->assertOk();
        $this->assertSame(2, $load->fresh()->enrollment_revision);
        $this->assertSame('enrolled', $dropped->fresh()->enrollment_status);
        $this->assertSame('enrolled', $omittedItem->fresh()->enrollment_status);
        $this->assertSame([$omittedItem->id, $dropped->id], $load->items()->orderBy('id')->pluck('id')->all());
        $this->assertSame(0, AuditLog::sole()->facts['dropped_count']);
    }

    public function test_failed_audit_rolls_back_enrollment_items_revision_and_verification(): void
    {
        $load = $this->enrollment();
        $omitted = $this->offering('00124');
        $load->items()->create(['class_offering_id' => $omitted->id, 'enrollment_status' => 'enrolled']);
        $preview = $this->ready(); $before = $this->snapshot();
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('log')->once()->andThrow(new \RuntimeException('Controlled audit failure')));
        $this->commit($preview['preview_token'])->assertStatus(500);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_owner_private_drafts_are_never_exposed_or_changed_during_successful_import(): void
    {
        $paths = ['ocr/study-load/'.$this->student->id.'/draft.json' => 'PRIVATE-STUDENT-DRAFT-BYTES',
            'ocr/teaching-load/'.$this->faculty->id.'/draft.json' => 'PRIVATE-FACULTY-DRAFT-BYTES'];
        foreach ($paths as $path => $bytes) Storage::disk('local')->put($path, $bytes);
        $this->get(route('admin.academic.import'))->assertOk()->assertDontSee('PRIVATE-STUDENT-DRAFT-BYTES')->assertDontSee('PRIVATE-FACULTY-DRAFT-BYTES')->assertViewHas('draft', null);
        $preview = $this->ready(); $this->commit($preview['preview_token'])->assertOk();
        foreach ($paths as $path => $bytes) {
            $this->assertSame(hash('sha256', $bytes), hash('sha256', Storage::disk('local')->get($path)));
            Storage::disk('public')->assertMissing($path);
        }
        $this->assertEqualsCanonicalizing(array_keys($paths), Storage::disk('local')->allFiles('ocr'));
    }

    public function test_imported_student_sees_all_meetings_and_new_subject_request_reaches_exact_instructor(): void
    {
        $preview = $this->ready(); $this->commit($preview['preview_token'])->assertOk();
        $item = StudyLoad::sole()->items()->sole();
        $this->freshActor($this->student);
        $this->get(route('student.study-load'))->assertOk()->assertSee('Monday')->assertSee('Wednesday')->assertSee('Friday')->assertSee('00123');
        $this->post(route('student.requests.store'), ['study_load_item_id' => $item->id, 'concern_title' => 'Project feedback',
            'concern_description' => 'Please help me review the scope of my course project.', 'preferred_mode' => 'Either', 'privacy_acknowledgment' => true])
            ->assertRedirect()->assertSessionHasNoErrors();
        $request = ConsultationRequest::sole();
        $this->assertSame($this->faculty->id, $request->assigned_faculty_id);
        $this->assertSame($item->id, $request->study_load_item_id);
        $this->assertSame($this->faculty->id, $request->routingDecisions()->sole()->target_user_id);
        $this->assertSame(3, $item->classOffering->meetings()->count());
    }
}
