<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AppointmentSchedule, AuditLog, ClassOffering, ConsultationCase, ConsultationRequest, FacultyAssignment, StudyLoad, StudyLoadItem, Subject, User};
use App\Services\{AcademicOfferingService, AuditService};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class TeachingLoadAssignmentTest extends TestCase
{
    use RefreshDatabase;
    private User $admin;
    private User $faculty;
    private AcademicTerm $term;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-24 00:00:00', 'UTC'));
        $this->admin = $this->user('admin', 'IMPORT-ADMIN');
        $this->faculty = $this->user('faculty', '000FAC-01');
        $this->term = AcademicTerm::create(['term_name' => 'Fictional Faculty import term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->subject = Subject::create(['subject_code' => 'FIC101', 'subject_title' => 'Fictional subject', 'units' => 3, 'is_active' => true]);
    }

    private function migration(): object
    {
        return require (defined('FACULTY_IMPORT_DRAFT') ? FACULTY_IMPORT_DRAFT : base_path()).'/database/migrations/2026_09_24_000080_add_faculty_assignment_verification.php';
    }

    private function user(string $role, string $identity): User
    {
        return User::forceCreate(['name' => 'Fictional '.$identity, 'institutional_id' => $identity, 'email' => strtolower($identity).'@example.test',
            'password' => 'password123', 'role' => $role, 'account_status' => 'active']);
    }

    private function block(string $day = 'Monday', string $start = '09:00:00', string $end = '10:00:00'): array
    {
        return ['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end, 'room_or_link' => 'Fictional Room A', 'delivery_mode' => 'Face-to-face'];
    }

    private function offering(string $edp = '00071', ?array $blocks = null): ClassOffering
    {
        $blocks ??= [$this->block()];
        $offering = ClassOffering::create(['academic_term_id' => $this->term->id, 'subject_id' => $this->subject->id,
            'edp_code' => $edp, 'program_code' => 'BSIT', 'section_code' => '1A', 'status' => 'active', 'schedule_revision' => 1] + $blocks[0]);
        foreach ($blocks as $index => $block) $offering->meetings()->create($block + ['position' => $index + 1]);
        return $offering;
    }

    private function assign(ClassOffering $offering, ?User $faculty = null, bool $active = true): FacultyAssignment
    {
        return FacultyAssignment::create(['class_offering_id' => $offering->id, 'faculty_user_id' => ($faculty ?? $this->faculty)->id,
            'assignment_type' => 'instructor', 'is_active' => $active]);
    }

    private function import(array $offerings, array $verification = [], ?callable $review = null, ?User $actor = null): \Illuminate\Support\Collection
    {
        return app(AcademicOfferingService::class)->assignReviewedTeachingLoad($this->faculty,
            array_map(fn ($offering) => ['offering_id' => $offering->id, 'schedule_revision' => $offering->schedule_revision], $offerings),
            array_replace(['source_reference' => 'Fictional registrar receipt TEST-001', 'verified' => true, 'restore_offering_ids' => []], $verification),
            $actor ?? $this->admin, $review ?? function (array $context): void {
                $this->assertSame($this->faculty->id, $context['faculty']->id);
                $this->assertSame($this->term->id, $context['term']->id);
                $this->assertCount(1, $context['current_terms']);
                foreach ($context['offerings'] as $offering) {
                    $this->assertTrue($offering->relationLoaded('subject') && $offering->relationLoaded('meetings') && $offering->relationLoaded('facultyAssignments'));
                }
            });
    }

    private function invalid(callable $operation, string $field): void
    {
        try { $operation(); $this->fail('Expected validation for '.$field); }
        catch (ValidationException $error) { $this->assertArrayHasKey($field, $error->errors()); }
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['class_offerings', 'class_offering_meetings', 'faculty_assignments', 'consultation_requests', 'consultation_cases', (new AppointmentSchedule)->getTable(), 'audit_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function booking(string $start, string $end, string $status = 'confirmed', ?User $student = null, ?User $provider = null): AppointmentSchedule
    {
        $number = ConsultationRequest::count() + 1;
        $student ??= $this->user('student', 'FIC-BOOKING-'.$number);
        $provider ??= $this->faculty;
        $request = ConsultationRequest::create(['request_number' => 'FIC-IMPORT-'.$number, 'student_id' => $student->id,
            'academic_term_id' => $this->term->id, 'assigned_faculty_id' => $provider->id, 'request_type' => 'general',
            'concern_title' => 'Fictional consultation', 'concern_description' => 'Fictional private consultation record.',
            'preferred_mode' => 'Either', 'request_status' => 'schedule_proposed', 'submitted_at' => now()]);
        $case = ConsultationCase::create(['case_number' => 'FIC-CASE-'.$number, 'consultation_request_id' => $request->id,
            'student_id' => $student->id, 'assigned_user_id' => $provider->id, 'assigned_role' => 'faculty', 'case_status' => 'scheduled',
            'priority' => 'Normal', 'opened_at' => now()]);
        $meeting = AppointmentSchedule::create(['consultation_case_id' => $case->id, 'student_id' => $student->id,
            'provider_user_id' => $provider->id, 'scheduled_start' => SchoolTime::utc(SchoolTime::at(substr($start, 0, 10), substr($start, 11))),
            'scheduled_end' => SchoolTime::utc(SchoolTime::at(substr($end, 0, 10), substr($end, 11))), 'mode' => 'Online', 'status' => $status,
            'proposed_by' => $provider->id, 'meeting_number' => 1, 'revision' => 1]);
        $case->update(['current_appointment_id' => $meeting->id]);
        return $meeting;
    }

    public function test_batch_assigns_two_classes_and_stamps_server_owned_provenance_without_changing_meetings(): void
    {
        $first = $this->offering(); $second = $this->offering('00072', [$this->block('Tuesday')]);
        $before = DB::table('class_offering_meetings')->get()->all();
        $result = $this->import([$second, $first]);
        $this->assertSame([$first->id, $second->id], $result->modelKeys());
        foreach (FacultyAssignment::all() as $assignment) {
            $this->assertSame($this->faculty->id, (int) $assignment->faculty_user_id);
            $this->assertSame('Fictional registrar receipt TEST-001', $assignment->source_reference);
            $this->assertSame($this->admin->id, $assignment->verified_by);
            $this->assertSame(2, $assignment->verified_schedule_revision);
            $this->assertSame('2026-09-24 00:00:00', $assignment->getRawOriginal('verified_at'));
        }
        $this->assertEquals($before, DB::table('class_offering_meetings')->get()->all());
        $this->assertSame([2, 2], $result->pluck('schedule_revision')->all());
        $this->assertDatabaseCount('audit_logs', 2);
        foreach (AuditLog::all() as $audit) {
            $this->assertSame('ocr_review', $audit->facts['source_kind']);
            $this->assertArrayNotHasKey('source_reference', $audit->facts);
        }
    }

    public function test_reverification_reuses_assignment_identity_and_omissions_are_untouched(): void
    {
        $first = $this->offering(); $omitted = $this->offering('00073', [$this->block('Friday')]);
        $pair = $this->assign($first); $other = $this->assign($omitted); $before = $other->fresh()->getAttributes();
        $this->import([$first], review: function ($context) use ($omitted, $pair): void {
            $this->assertSame([$omitted->id], $context['omitted_active_offering_ids']);
            $this->assertSame($pair->id, $context['offerings']->first()->facultyAssignments->sole()->id);
        });
        $this->assertSame($pair->id, $first->facultyAssignments()->sole()->id);
        $this->assertSame($before, $other->fresh()->getAttributes());
        $this->assertSame(1, $omitted->fresh()->schedule_revision);
    }

    public function test_inactive_pair_needs_explicit_exact_restoration_and_preserves_other_history(): void
    {
        $offering = $this->offering(); $pair = $this->assign($offering, active: false);
        $other = $this->assign($offering, $this->user('faculty', 'FIC-HISTORY'), false); $before = $other->fresh()->getAttributes();
        $this->invalid(fn () => $this->import([$offering]), 'restore_offering_ids');
        $this->invalid(fn () => $this->import([$offering], ['restore_offering_ids' => [$offering->id, 999]]), 'restore_offering_ids');
        $this->assertSame(1, $offering->fresh()->schedule_revision);
        $this->import([$offering], ['restore_offering_ids' => [$offering->id]]);
        $this->assertTrue($pair->fresh()->is_active);
        $this->assertSame($before, $other->fresh()->getAttributes());
    }

    public function test_different_or_multiple_current_instructors_block_the_whole_batch(): void
    {
        $first = $this->offering(); $second = $this->offering('00072', [$this->block('Tuesday')]);
        $other = $this->assign($second, $this->user('faculty', 'FIC-OTHER')); $before = $this->snapshot();
        $this->invalid(fn () => $this->import([$first, $second]), 'offerings');
        $this->assertSame($before, $this->snapshot());
        $this->assign($second); $before = $this->snapshot();
        $this->invalid(fn () => $this->import([$first, $second]), 'offerings');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_stale_one_of_many_revisions_does_not_commit_any_assignment(): void
    {
        $first = $this->offering(); $second = $this->offering('00072', [$this->block('Tuesday')]);
        ClassOffering::whereKey($second->id)->update(['schedule_revision' => 2]); $before = $this->snapshot();
        $this->invalid(fn () => $this->import([$first, $second]), 'schedule_revision');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_current_active_admin_and_faculty_are_rechecked(): void
    {
        $offering = $this->offering();
        foreach (['student', 'faculty', 'dean', 'guidance_sao'] as $role) {
            try { $this->import([$offering], actor: $this->user($role, 'FIC-ACTOR-'.$role)); $this->fail('Unauthorized actor.'); }
            catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
        }
        User::whereKey($this->faculty->id)->update(['account_status' => 'inactive']);
        $this->invalid(fn () => $this->import([$offering]), 'faculty_user_id');
        User::whereKey($this->admin->id)->update(['account_status' => 'inactive']);
        try { $this->import([$offering]); $this->fail('Revoked Admin.'); }
        catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
        $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_staff_profile_identifier_disagreement_blocks_without_guessing(): void
    {
        $offering = $this->offering();
        DB::table('staff_profiles')->insert(['user_id' => $this->faculty->id, 'employee_number' => 'WRONG-ACCOUNT', 'can_accept_consultations' => true]);
        $this->invalid(fn () => $this->import([$offering]), 'faculty_user_id');
        $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_unique_current_term_and_philippine_date_edges_are_required(): void
    {
        $offering = $this->offering(); $this->term->update(['end_date' => '2026-09-23']);
        $this->invalid(fn () => $this->import([$offering]), 'academic_term_id');
        $this->term->update(['start_date' => '2026-09-24', 'end_date' => '2026-09-24']);
        $this->travelTo(Carbon::parse('2026-09-23 16:00:00', 'UTC'));
        $this->assertSame(2, $this->import([$offering])->sole()->schedule_revision);
        $this->travelTo(Carbon::parse('2026-09-24 16:00:00', 'UTC'));
        $this->invalid(fn () => $this->import([$offering->fresh()]), 'academic_term_id');
    }

    public function test_inactive_class_subject_and_incomplete_meetings_reject(): void
    {
        $offering = $this->offering(); $offering->update(['status' => 'inactive']);
        $this->invalid(fn () => $this->import([$offering]), 'offerings');
        $offering->update(['status' => 'active']); $this->subject->update(['is_active' => false]);
        $this->invalid(fn () => $this->import([$offering]), 'offerings');
        $this->subject->update(['is_active' => true]); $offering->meetings()->delete();
        $this->invalid(fn () => $this->import([$offering]), 'meetings');
        $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_two_previously_unassigned_batch_classes_cannot_overlap(): void
    {
        $first = $this->offering(); $second = $this->offering('00072', [$this->block('Monday', '09:30:00', '10:30:00')]);
        $before = $this->snapshot(); $this->invalid(fn () => $this->import([$first, $second]), 'offerings');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_omitted_existing_class_still_prevents_new_teaching_conflict(): void
    {
        $existing = $this->offering(); $this->assign($existing);
        $new = $this->offering('00072', [$this->block('Monday', '09:30:00', '10:30:00')]);
        $this->invalid(fn () => $this->import([$new]), 'faculty_user_id');
        $this->assertDatabaseCount('faculty_assignments', 1);
    }

    public function test_existing_consultation_blocks_new_teaching_commitment_without_mutating_history(): void
    {
        $offering = $this->offering(); $this->booking('2026-09-28 09:15', '2026-09-28 09:45');
        $before = $this->snapshot(); $this->invalid(fn () => $this->import([$offering]), 'offerings');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_ongoing_and_cross_midnight_bookings_are_checked(): void
    {
        $ongoing = $this->offering('00071', [$this->block('Thursday', '08:10:00', '09:00:00')]);
        $this->booking('2026-09-24 07:50', '2026-09-24 08:20');
        $this->invalid(fn () => $this->import([$ongoing]), 'offerings');
        $midnight = $this->offering('00072', [$this->block('Friday', '00:00:00', '01:00:00')]);
        $this->booking('2026-09-24 23:45', '2026-09-25 00:15');
        $this->invalid(fn () => $this->import([$midnight]), 'offerings');
        $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_new_instructor_import_checks_enrolled_student_booking_with_another_provider(): void
    {
        $offering = $this->offering();
        $student = $this->user('student', 'FIC-ENROLLED');
        $other = $this->user('faculty', 'FIC-OTHER-PROVIDER');
        $load = StudyLoad::create(['student_user_id' => $student->id, 'academic_term_id' => $this->term->id,
            'program_code' => 'BSIT', 'program_name' => 'Fictional program', 'year_level' => '1',
            'verified_at' => now(), 'enrollment_status' => 'officially_enrolled']);
        StudyLoadItem::create(['study_load_id' => $load->id, 'class_offering_id' => $offering->id, 'enrollment_status' => 'enrolled']);
        $this->booking('2026-09-28 09:15', '2026-09-28 09:45', 'pending_student_confirmation', $student, $other);
        $before = $this->snapshot();
        $this->invalid(fn () => $this->import([$offering]), 'offerings');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_restoring_inactive_assignment_rechecks_bookings_and_does_not_activate_on_conflict(): void
    {
        $offering = $this->offering(); $assignment = $this->assign($offering, active: false);
        $this->booking('2026-09-28 09:15', '2026-09-28 09:45');
        $before = $this->snapshot();
        $this->invalid(fn () => $this->import([$offering], ['restore_offering_ids' => [$offering->id]]), 'offerings');
        $this->assertSame($before, $this->snapshot());
        $this->assertFalse($assignment->fresh()->is_active);
    }

    public function test_same_instructor_reverification_adds_no_occupied_time_and_retains_existing_booking(): void
    {
        $offering = $this->offering(); $this->assign($offering);
        $booking = $this->booking('2026-09-28 09:15', '2026-09-28 09:45'); $before = $booking->fresh()->getAttributes();
        $this->import([$offering]);
        $this->assertSame($before, $booking->fresh()->getAttributes());
        $this->assertSame(2, $offering->fresh()->schedule_revision);
    }

    public function test_locked_matcher_rejection_precedes_any_write(): void
    {
        $offering = $this->offering(); $before = $this->snapshot();
        $this->invalid(fn () => $this->import([$offering], review: fn () => throw ValidationException::withMessages(['document' => 'Fictional stale review'])), 'document');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_second_audit_failure_rolls_back_first_assignment_and_both_revisions(): void
    {
        $first = $this->offering(); $second = $this->offering('00072', [$this->block('Tuesday')]); $before = $this->snapshot();
        $real = new AuditService; $calls = 0; $mock = Mockery::mock(AuditService::class);
        $mock->shouldReceive('log')->twice()->andReturnUsing(function (...$arguments) use (&$calls, $real) {
            if (++$calls === 2) throw new RuntimeException('Fictional second audit failure');
            return $real->log(...$arguments);
        });
        $this->app->instance(AuditService::class, $mock);
        try { $this->import([$first, $second]); $this->fail('Expected failed audit.'); }
        catch (RuntimeException $error) { $this->assertSame('Fictional second audit failure', $error->getMessage()); }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_manual_assignment_clears_ocr_provenance_only_on_new_current_pair(): void
    {
        $offering = $this->import([$this->offering()])->sole();
        $old = $offering->facultyAssignments()->sole(); $before = $old->getAttributes();
        $other = $this->user('faculty', 'FIC-MANUAL');
        app(AcademicOfferingService::class)->assignInstructor($offering, $other->id, 2, $this->admin);
        $new = $offering->facultyAssignments()->where('is_active', true)->sole();
        $this->assertNull($new->source_reference); $this->assertNull($new->verified_at); $this->assertNull($new->verified_by); $this->assertNull($new->verified_schedule_revision);
        $this->assertFalse($old->fresh()->is_active);
        foreach (['source_reference', 'verified_by', 'verified_at', 'verified_schedule_revision'] as $field) $this->assertSame($before[$field], $old->fresh()->getRawOriginal($field));
        $this->assertSame('authorized_manual_entry', AuditLog::orderByDesc('id')->first()->facts['source_kind']);
    }

    public function test_later_class_edit_keeps_source_as_a_previous_revision_without_false_current_verification(): void
    {
        $offering = $this->import([$this->offering()])->sole(); $assignment = $offering->facultyAssignments()->sole();
        $saved = app(AcademicOfferingService::class)->save($offering, ['academic_term_id' => $this->term->id, 'subject_id' => $this->subject->id,
            'edp_code' => $offering->edp_code, 'status' => 'active', 'schedule_revision' => 2, 'meetings' => [$this->block('Tuesday')]], $this->admin);
        $this->assertSame(3, $saved->schedule_revision); $this->assertSame(2, $assignment->fresh()->verified_schedule_revision);
        $this->assertSame('Fictional registrar receipt TEST-001', $assignment->fresh()->source_reference);
    }

    public function test_unverified_forged_metadata_and_duplicate_offerings_cannot_commit(): void
    {
        $offering = $this->offering();
        $this->invalid(fn () => $this->import([$offering], ['verified' => false]), 'verified');
        $this->invalid(fn () => $this->import([$offering], ['source_reference' => '   ']), 'source_reference');
        foreach (['source_kind', 'verified_by', 'verified_at', 'verified_schedule_revision'] as $field) $this->invalid(fn () => $this->import([$offering], [$field => 'forged']), 'document');
        $this->invalid(fn () => $this->import([$offering, $offering]), 'offerings.0.offering_id');
        $this->assertDatabaseCount('faculty_assignments', 0);
    }

    public function test_migration_preserves_original_rows_and_refuses_discarding_any_provenance(): void
    {
        if (DB::getDriverName() !== 'sqlite') $this->markTestSkipped('Native DDL uses a standalone preservation probe.');
        $offering = $this->offering(); $assignment = $this->assign($offering);
        $columns = ['source_reference', 'verified_by', 'verified_at', 'verified_schedule_revision'];
        $before = collect($assignment->fresh()->getAttributes())->except($columns)->all();
        foreach ($columns as $column) $this->assertNull($assignment->fresh()->getRawOriginal($column));
        $this->migration()->down(); $this->assertFalse(Schema::hasColumn('faculty_assignments', 'verified_at'));
        $this->migration()->up();
        $this->assertSame($before, collect($assignment->fresh()->getAttributes())->except($columns)->all());
        $rejected = false;
        try { DB::table('faculty_assignments')->where('id', $assignment->id)->update(['verified_schedule_revision' => 0]); }
        catch (QueryException) { $rejected = true; }
        $this->assertTrue($rejected);
        $this->import([$offering]);
        try { $this->migration()->down(); $this->fail('Verification history discarded.'); }
        catch (RuntimeException $error) { $this->assertStringContainsString('history cannot be discarded', $error->getMessage()); }
        $this->assertSame(2, $assignment->fresh()->verified_schedule_revision);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }
}
