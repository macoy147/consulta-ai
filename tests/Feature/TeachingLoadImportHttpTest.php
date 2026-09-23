<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AuditLog, ClassOffering, FacultyAssignment, Subject, User};
use App\Services\{AuditService, TrOcrReader};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Crypt, DB, Route, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class TeachingLoadImportHttpTest extends TestCase
{
    use RefreshDatabase;
    private const KEY = 'academic.teaching_load_import';
    private User $admin;
    private User $faculty;
    private AcademicTerm $term;
    private ClassOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-24 00:00:00', 'UTC'));
        config(['ocr.trocr.enabled' => false]); Storage::fake('local'); Storage::fake('public');
        $this->admin = $this->user('admin', 'FAC-IMPORT-ADM', 'Registrar Example');
        $this->faculty = $this->user('faculty', '000Fac-01', 'Example, Avery B.');
        $this->term = AcademicTerm::create(['term_name' => 'Fictional teaching term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->offering = $this->offering('00123');
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40))->actingAs($this->admin);
    }

    private function user(string $role, string $id, string $name): User
    {
        return User::create(['name' => $name, 'email' => strtolower($id).'@example.test', 'institutional_id' => $id,
            'password' => 'password123', 'role' => $role, 'account_status' => 'active']);
    }

    private function offering(string $edp, string $day = 'Monday'): ClassOffering
    {
        $subject = Subject::firstOrCreate(['subject_code' => 'IT-TEST 4'], ['subject_title' => 'Fictional test course', 'units' => 3, 'is_active' => true]);
        $offering = ClassOffering::create(['academic_term_id' => $this->term->id, 'subject_id' => $subject->id, 'edp_code' => $edp,
            'section_code' => '4A', 'status' => 'active', 'day_of_week' => $day, 'start_time' => '13:30:00', 'end_time' => '14:30:00',
            'room_or_link' => 'Example room', 'delivery_mode' => 'Face-to-face', 'schedule_revision' => 1]);
        $offering->meetings()->create(['position' => 1, 'day_of_week' => $day, 'start_time' => '13:30:00', 'end_time' => '14:30:00',
            'room_or_link' => 'Example room', 'delivery_mode' => 'Face-to-face']);
        return $offering;
    }

    private function payload(array $fields = [], array $row = []): array
    {
        return ['faculty_user_id' => $this->faculty->id, 'fields' => array_replace(['faculty_name' => $this->faculty->name,
            'faculty_id' => '000Fac-01', 'department' => '', 'semester' => '1st Semester', 'school_year' => '2026-2027'], $fields),
            'subjects' => [array_replace(['edp_code' => '00123', 'subject_code' => 'IT-TEST 4', 'type' => '', 'units' => '3',
                'section' => '4A', 'days' => 'Monday', 'time' => '1:30 PM - 2:30 PM', 'room' => 'Example room'], $row)],
            'is_sample' => false, 'truncated' => false, 'review_confirmed' => true];
    }

    private function url(?string $action = null): string
    {
        return route('admin.academic.teaching-import'.($action ? '.'.$action : ''));
    }

    private function ready(?array $payload = null): array
    {
        return $this->postJson($this->url('preview'), $payload ?? $this->payload())->assertOk()->assertJsonPath('ready', true)
            ->assertJsonStructure(['preview_token', 'expires_at'])->json();
    }

    private function commit(string $token, array $changes = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson($this->url('commit'), array_replace(['preview_token' => $token, 'source_reference' => 'Institutional receipt PRIVATE-FAC-001',
            'verified' => true, 'restore_offering_ids' => []], $changes));
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'staff_profiles', 'academic_terms', 'subjects', 'class_offerings', 'class_offering_meetings', 'faculty_assignments',
            'study_loads', 'study_load_items', 'consultation_requests', 'consultation_cases', 'appointments', 'availability_slots', 'audit_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function freshActor(User $user): void
    {
        $this->flushSession(); $this->app['session']->regenerate();
        $this->withCookie(config('session.cookie'), session()->getId())->actingAs($user);
    }

    public function test_page_and_every_action_require_active_admin_and_all_session_operations_are_serialized(): void
    {
        $this->get($this->url())->assertOk()->assertSee('Import a teaching load')->assertSee('Faculty account')->assertSee('PDF, JPG, PNG or WebP')
            ->assertSee('independently supplied institutional source')->assertViewHas('draft', null)->assertHeader('Cache-Control', 'no-store, private');
        foreach ([null, 'parse', 'recognize', 'preview', 'commit', 'cancel'] as $action) {
            $route = Route::getRoutes()->getByName('admin.academic.teaching-import'.($action ? '.'.$action : ''));
            $this->assertGreaterThanOrEqual(20, $route->locksFor()); $this->assertContains('role:admin', $route->gatherMiddleware());
        }
        auth()->logout(); $this->flushSession(); $this->get($this->url())->assertRedirect(route('login'));
        foreach (['parse', 'recognize', 'preview', 'commit', 'cancel'] as $action) $this->postJson($this->url($action), [])->assertRedirect(route('login'));
        foreach (['student', 'faculty', 'dean', 'guidance_sao'] as $role) {
            $this->freshActor($this->user($role, 'CHECK-'.$role, 'Example '.$role)); $this->get($this->url())->assertForbidden();
            foreach (['parse', 'recognize', 'preview', 'commit', 'cancel'] as $action) $this->postJson($this->url($action), [])->assertForbidden();
        }
        $this->admin->update(['account_status' => 'inactive']); $this->freshActor($this->admin->fresh());
        $this->get($this->url())->assertRedirect(route('login')); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_parse_recognize_preview_and_cancel_never_write_academic_or_owner_files(): void
    {
        $before = $this->snapshot(); $raw = "Faculty Name: Example, Avery B.\nFaculty ID: 000Fac-01\nSemester: 1st Semester\nSchool Year: 2026-2027";
        $this->postJson($this->url('parse'), ['raw_text' => $raw])->assertOk()->assertJsonPath('fields.faculty_id', '000Fac-01')->assertHeader('Cache-Control', 'no-store, private');
        $this->mock(TrOcrReader::class, fn ($mock) => $mock->shouldReceive('readTeachingLoad')->once()->andReturn(['engine' => 'trocr', 'text' => $raw]));
        $this->post($this->url('recognize'), ['image' => UploadedFile::fake()->image('teaching.png', 80, 80)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('engine', 'trocr')->assertHeader('Cache-Control', 'no-store, private');
        $this->ready(); $this->postJson($this->url('cancel'))->assertOk()->assertJsonPath('cancelled', true);
        $this->assertSame($before, $this->snapshot()); $this->assertSame([], Storage::disk('local')->allFiles('ocr')); $this->assertNull(session(self::KEY));
    }

    public function test_invalid_private_paths_malformed_inputs_and_nonimage_uploads_are_rejected(): void
    {
        $path = 'ocr/teaching-load/'.$this->faculty->id.'/draft.json'; Storage::disk('local')->put($path, 'OWNER-PRIVATE-MARKER');
        $before = $this->snapshot();
        foreach ([['fields' => 'invalid'], ['subjects' => []], ['subjects' => 'invalid'], ['raw_text' => str_repeat('x', 40001)],
            ['path' => $path], ['draft_path' => '../'.$path], ['faculty_user_id' => 999999], ['verified' => true]] as $change) {
            $this->postJson($this->url('preview'), array_replace($this->payload(), $change))->assertUnprocessable();
        }
        $this->postJson($this->url('parse'), ['raw_text' => 'text', 'path' => $path])->assertUnprocessable();
        $this->postJson($this->url('parse'), ['raw_text' => $path])->assertOk()->assertDontSee('OWNER-PRIVATE-MARKER');
        $this->post($this->url('recognize'), ['image' => UploadedFile::fake()->create('document.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame($before, $this->snapshot()); $this->assertSame('OWNER-PRIVATE-MARKER', Storage::disk('local')->get($path));
    }

    public function test_bad_matches_unreviewed_sample_and_known_source_omissions_cannot_mint_token(): void
    {
        foreach ([['days' => 'Tuesday'], ['room' => 'Wrong room'], ['subject_code' => 'WRONG'], ['edp_code' => '99999']] as $change) {
            $this->postJson($this->url('preview'), $this->payload([], $change))->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        }
        foreach (['truncated', 'is_sample'] as $flag) {
            $payload = $this->payload(); $payload[$flag] = true;
            $this->postJson($this->url('preview'), $payload)->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        }
        $payload = $this->payload(); $payload['review_confirmed'] = false;
        $this->postJson($this->url('preview'), $payload)->assertUnprocessable();
        foreach (['FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD', 'SAMPLE TEACHING LOAD'] as $raw) {
            $payload = $this->payload(); $payload['raw_text'] = $raw;
            $this->postJson($this->url('preview'), $payload)->assertOk()->assertJsonPath('ready', false)->assertJsonMissingPath('preview_token');
        }
        $payload = $this->payload(); $payload['raw_text'] = "00123 IT-TEST 4 3 4A MON 1:30 PM - 2:30 PM Example room\n00124 IT-TEST 4 3 4A TUE 1:30 PM - 2:30 PM Example room";
        $this->postJson($this->url('preview'), $payload)->assertOk()->assertJsonPath('ready', false)
            ->assertJsonFragment(['Review every source row before matching this document.']);
        $this->assertNull(session(self::KEY)); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_encrypted_preview_is_bounded_and_does_not_expose_original_text_or_fingerprint(): void
    {
        $payload = $this->payload(); $payload['raw_text'] = 'PRIVATE-ORIGINAL-TEXT';
        $response = $this->postJson($this->url('preview'), $payload)->assertOk()->assertJsonPath('ready', true)->assertJsonMissingPath('input')
            ->assertJsonMissingPath('fingerprint')->assertHeader('Cache-Control', 'no-store, private');
        $encrypted = session(self::KEY); $this->assertIsString($encrypted); $this->assertStringNotContainsString($this->faculty->name, $encrypted);
        $plain = Crypt::decryptString($encrypted); $this->assertStringNotContainsString('PRIVATE-ORIGINAL-TEXT', $plain);
        $stored = json_decode($plain, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($this->admin->id, $stored['actor_id']); $this->assertSame(hash('sha256', $response->json('preview_token')), $stored['token_hash']);
        $this->assertSame(now()->addMinutes(15)->timestamp, $stored['expires_at']); $this->assertSame('000Fac-01', $stored['preview']['input']['fields']['faculty_id']);
        $this->assertArrayNotHasKey('raw_text', $stored['preview']['input']); $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_copied_session_state_cannot_cross_admin_accounts(): void
    {
        $preview = $this->ready(); $other = $this->user('admin', 'OTHER-ADMIN', 'Other registrar');
        $this->actingAs($other)->withSession(['password_hash_web' => $other->password]); session()->save();
        $this->commit($preview['preview_token'])->assertStatus(409); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_session_rotation_corruption_and_malformed_decrypted_state_fail_closed(): void
    {
        $preview = $this->ready(); session()->migrate(); $this->withCookie(config('session.cookie'), session()->getId());
        $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready(); session()->put(self::KEY, 'invalid'); session()->save(); $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready(); $stored = json_decode(Crypt::decryptString(session(self::KEY)), true); $stored['preview']['faculty_id'] = ['invalid'];
        session()->put(self::KEY, Crypt::encryptString(json_encode($stored))); session()->save();
        $this->commit($preview['preview_token'])->assertStatus(409); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_expired_cancelled_superseded_and_failed_new_review_tokens_cannot_commit(): void
    {
        $preview = $this->ready(); $this->travel(15)->minutes(); $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready(); $this->postJson($this->url('cancel'))->assertOk(); $this->commit($preview['preview_token'])->assertStatus(409);
        $old = $this->ready(); $new = $this->ready(); $this->assertNotSame($old['preview_token'], $new['preview_token']); $this->commit($old['preview_token'])->assertStatus(409);
        $preview = $this->ready(); $this->postJson($this->url('preview'), $this->payload([], ['edp_code' => '99999']))->assertOk()->assertJsonPath('ready', false);
        $this->commit($preview['preview_token'])->assertStatus(409); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_new_parse_failed_recognition_and_page_reload_invalidate_old_review(): void
    {
        $preview = $this->ready(); $this->postJson($this->url('parse'), ['raw_text' => 'Different document'])->assertOk(); $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready(); $this->postJson($this->url('recognize'), ['image' => 'bad'])->assertUnprocessable(); $this->commit($preview['preview_token'])->assertStatus(409);
        $preview = $this->ready(); $this->get($this->url())->assertOk(); $this->commit($preview['preview_token'])->assertStatus(409);
    }

    public function test_changed_class_identity_schedule_and_term_require_new_review_without_partial_write(): void
    {
        foreach ([fn () => $this->offering->increment('schedule_revision'), fn () => $this->term->update(['end_date' => '2026-12-30'])] as $change) {
            $preview = $this->ready(); $change(); $before = $this->snapshot(); $this->commit($preview['preview_token'])->assertStatus(409);
            $this->assertSame($before, $this->snapshot()); $this->assertNull(session(self::KEY));
        }
        $preview = $this->ready(); $this->offering->meetings()->update(['delivery_mode' => 'Online']);
        $this->commit($preview['preview_token'])->assertStatus(409); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_changed_instructor_and_revoked_faculty_or_admin_authority_cannot_commit(): void
    {
        $preview = $this->ready(); $other = $this->user('faculty', 'OTHER-FAC', 'Other instructor');
        $assignment = FacultyAssignment::create(['class_offering_id' => $this->offering->id, 'faculty_user_id' => $other->id, 'assignment_type' => 'instructor', 'is_active' => true]);
        $this->commit($preview['preview_token'])->assertStatus(409); $assignment->update(['is_active' => false]);
        $preview = $this->ready(); $this->faculty->update(['account_status' => 'inactive']); $this->commit($preview['preview_token'])->assertStatus(409);
        $this->faculty->update(['account_status' => 'active']); $preview = $this->ready();
        $this->admin->update(['role' => 'faculty']); $this->actingAs($this->admin->fresh()); $this->commit($preview['preview_token'])->assertForbidden();
        $this->assertDatabaseMissing('faculty_assignments', ['faculty_user_id' => $this->faculty->id]);
    }

    public function test_deactivated_admin_is_signed_out_and_cannot_reuse_review(): void
    {
        $preview = $this->ready(); $this->admin->update(['account_status' => 'inactive']); $this->actingAs($this->admin->fresh());
        $this->commit($preview['preview_token'])->assertRedirect(route('login')); $this->assertNull(session(self::KEY)); $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_source_attestation_and_exact_commit_fields_are_required(): void
    {
        $preview = $this->ready();
        foreach ([['source_reference' => ''], ['source_reference' => str_repeat('x', 256)], ['verified' => false], ['preview_token' => 'short'],
            ['faculty_user_id' => $this->faculty->id], ['reviewed_offerings' => []], ['verified_by' => $this->admin->id], ['source_kind' => 'manual']] as $change) {
            $this->commit($preview['preview_token'], $change)->assertUnprocessable();
        }
        $this->assertDatabaseCount('faculty_assignments', 0); $this->commit($preview['preview_token'])->assertOk();
    }

    public function test_verified_batch_is_one_use_and_source_provenance_is_visible_only_to_authorized_admin(): void
    {
        $preview = $this->ready(); $response = $this->commit($preview['preview_token'])->assertOk()->assertJsonPath('assignment_count', 1)->assertJsonStructure(['redirect_url']);
        $assignment = FacultyAssignment::sole(); $this->assertSame($this->faculty->id, $assignment->faculty_user_id); $this->assertSame($this->admin->id, $assignment->verified_by);
        $this->assertSame(2, $assignment->verified_schedule_revision); $this->assertSame('2026-09-24 00:00:00', $assignment->getRawOriginal('verified_at'));
        $audit = AuditLog::sole(); $this->assertSame('ocr_review', $audit->facts['source_kind']); $this->assertStringNotContainsString('PRIVATE-FAC', $audit->toJson());
        $this->assertStringNotContainsString($this->faculty->name, $audit->toJson()); $before = $this->snapshot(); $this->commit($preview['preview_token'])->assertStatus(409); $this->assertSame($before, $this->snapshot());
        $this->get($response->json('redirect_url'))->assertOk()->assertSee('Verified teaching source')->assertSee('Institutional receipt PRIVATE-FAC-001')->assertSee('Registrar Example');
        $this->offering->increment('schedule_revision');
        $this->get($response->json('redirect_url'))->assertOk()->assertSee('Previous teaching verification')->assertDontSee('Verified teaching source');
        $this->freshActor($this->faculty); $this->get($response->json('redirect_url'))->assertForbidden();
    }

    public function test_restore_is_explicit_omissions_stay_unchanged_and_ids_are_reused(): void
    {
        $pair = FacultyAssignment::create(['class_offering_id' => $this->offering->id, 'faculty_user_id' => $this->faculty->id, 'assignment_type' => 'instructor', 'is_active' => false]);
        $omitted = $this->offering('00456', 'Tuesday');
        $other = FacultyAssignment::create(['class_offering_id' => $omitted->id, 'faculty_user_id' => $this->faculty->id, 'assignment_type' => 'instructor', 'is_active' => true]);
        $beforeOther = $other->fresh()->getAttributes(); $preview = $this->ready();
        $this->assertSame([$omitted->id], $preview['preserved_omission_ids']); $this->assertSame([$this->offering->id], $preview['restore_required_ids']);
        $this->commit($preview['preview_token'])->assertUnprocessable()->assertJsonValidationErrors('restore_offering_ids');
        $this->commit($preview['preview_token'], ['restore_offering_ids' => [$omitted->id]])->assertUnprocessable();
        $this->commit($preview['preview_token'], ['restore_offering_ids' => [$this->offering->id]])->assertOk();
        $this->assertTrue($pair->fresh()->is_active); $this->assertSame($beforeOther, $other->fresh()->getAttributes()); $this->assertDatabaseCount('faculty_assignments', 2);
    }

    public function test_repeated_edp_rows_create_one_assignment_after_all_meetings_are_reviewed(): void
    {
        $this->offering->meetings()->create(['position' => 2, 'day_of_week' => 'Thursday', 'start_time' => '15:00:00', 'end_time' => '17:00:00',
            'room_or_link' => 'Example laboratory', 'delivery_mode' => 'Face-to-face']);
        $payload = $this->payload(); $payload['subjects'][] = array_replace($payload['subjects'][0], ['days' => 'Thursday', 'time' => '3 PM-5 PM', 'room' => 'Example laboratory', 'type' => 'L', 'units' => '3']);
        $preview = $this->ready($payload); $this->assertCount(1, $preview['groups']); $this->assertCount(2, $preview['rows']);
        $this->commit($preview['preview_token'])->assertOk()->assertJsonPath('assignment_count', 1); $this->assertDatabaseCount('faculty_assignments', 1);
        $this->assertCount(2, $this->offering->meetings);
    }

    public function test_failed_audit_rolls_back_assignments_revisions_and_verification(): void
    {
        $preview = $this->ready(); $before = $this->snapshot();
        $this->mock(AuditService::class, fn ($mock) => $mock->shouldReceive('log')->once()->andThrow(new \RuntimeException('Fictional audit failure')));
        $this->commit($preview['preview_token'])->assertStatus(500); $this->assertSame($before, $this->snapshot());
    }

    public function test_import_preserves_both_owner_drafts_and_student_import_session_state(): void
    {
        $paths = ['ocr/teaching-load/'.$this->faculty->id.'/draft.json' => 'FACULTY-PRIVATE-DRAFT', 'ocr/study-load/888/draft.json' => 'STUDENT-PRIVATE-DRAFT'];
        foreach ($paths as $path => $value) Storage::disk('local')->put($path, $value);
        session()->put('academic.study_load_import', 'UNRELATED-STUDENT-REVIEW'); session()->save();
        $this->get($this->url())->assertOk()->assertDontSee('FACULTY-PRIVATE-DRAFT')->assertDontSee('STUDENT-PRIVATE-DRAFT')->assertViewHas('draft', null);
        $preview = $this->ready(); $this->commit($preview['preview_token'])->assertOk();
        $this->assertSame('UNRELATED-STUDENT-REVIEW', session('academic.study_load_import'));
        foreach ($paths as $path => $value) { $this->assertSame(hash('sha256', $value), hash('sha256', Storage::disk('local')->get($path))); Storage::disk('public')->assertMissing($path); }
        $this->assertEqualsCanonicalizing(array_keys($paths), Storage::disk('local')->allFiles('ocr'));
    }
}
