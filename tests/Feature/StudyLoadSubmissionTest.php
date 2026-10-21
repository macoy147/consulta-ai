<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, ClassOffering, StudyLoad, Subject, User};
use App\Services\{AuditService, StudyLoadImportMatcher, StudyLoadSubmissionService};
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Schema, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class StudyLoadSubmissionTest extends TestCase
{
    private User $student;
    private User $admin;
    private User $faculty;
    private AcademicTerm $term;
    private ClassOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        // A submission test must never migrate the developer's working database.
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-10-21 04:00:00', 'UTC'));
        config(['ocr.trocr.enabled' => false, 'concern.enabled' => false]);
        Storage::fake('local');
        Storage::fake('public');
        $this->student = $this->user('student', '00123456', 'Example, Morgan A.');
        $this->admin = $this->user('admin', 'ADM-SUBMISSION', 'Registrar Example');
        $this->faculty = $this->user('faculty', 'FAC-SUBMISSION', 'Avery Example');
        $this->term = AcademicTerm::create(['term_name' => 'Current test term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->offering = $this->offering('00123');
        $this->saveDraft();
        $this->withCredentials()->withCookie(config('session.cookie'), Str::random(40));
    }

    private function service(): StudyLoadSubmissionService { return app(StudyLoadSubmissionService::class); }

    private function asActor(User $actor): static
    {
        // Each simulated person gets a fresh browser session; retained password hashes belong to the previous actor.
        $this->flushSession();
        $this->app['session']->regenerate();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->actingAs($actor);
        return $this;
    }

    private function user(string $role, string $id, string $name): User
    {
        return User::create(['name' => $name, 'email' => strtolower($id).'@example.test', 'institutional_id' => $id,
            'password' => 'password123', 'role' => $role, 'account_status' => 'active', 'email_verified_at' => now()]);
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

    private function draft(): array
    {
        return ['fields' => ['student_name' => $this->student->name, 'student_id' => '00123456', 'program' => 'BSIT',
            'year_level' => '4', 'section' => 'A', 'semester' => '1st Semester', 'school_year' => '2026-2027',
            'enrollment_status' => 'OFFICIALLY ENROLLED'],
            'subjects' => [['edp_code' => '00123', 'subject_code' => 'IT-TEST 4', 'type' => '', 'units' => '3',
                'days' => 'MWF', 'time' => '1:30 PM - 2:30 PM', 'room' => 'Example room']],
            'raw_text' => "Student Name: Example, Morgan A.\nStudent ID: 00123456\nProgram: BSIT\n"
                ."Semester: 1st Semester\nSchool Year: 2026-2027\n00123 IT-TEST 4 3 MWF 1:30 PM - 2:30 PM Example room",
            'reader' => 'tesseract', 'is_sample' => false, 'truncated' => false, 'verified' => false,
            'saved_at' => now()->toIso8601String()];
    }

    private function draftPath(): string { return 'ocr/study-load/'.$this->student->id.'/draft.json'; }

    private function saveDraft(?array $draft = null): string
    {
        $bytes = json_encode($draft ?? $this->draft(), JSON_THROW_ON_ERROR);
        Storage::disk('local')->put($this->draftPath(), $bytes);
        return hash('sha256', $bytes);
    }

    private function submit(?User $actor = null, array $changes = []): StudyLoad
    {
        return $this->service()->submit($actor ?? $this->student, array_replace([
            'draft_revision' => hash('sha256', Storage::disk('local')->get($this->draftPath())),
            'review_confirmed' => true,
        ], $changes), UploadedFile::fake()->image('study-load.png', 80, 80));
    }

    private function approval(StudyLoad $load): array
    {
        $review = $this->service()->review($this->admin, $load);
        $this->assertTrue($review['preview']['ready']);
        return ['submission_id' => $review['snapshot']['id'], 'review_fingerprint' => $review['preview']['fingerprint'],
            'program_name' => 'Fictional information technology program', 'source_reference' => 'Registrar source EXAMPLE-001',
            'verified' => true, 'restore_dropped_offering_ids' => []];
    }

    private function returnInput(StudyLoad $load): array
    {
        return ['submission_id' => $load->fresh()->verification_submission['id'], 'review_notes' => 'Please attach the complete current document.'];
    }

    private function invalid(callable $operation, ?string $field = null): void
    {
        try { $operation(); $this->fail('The invalid submission was accepted.'); }
        catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
            if ($field !== null) $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function forbidden(callable $operation, int $status = 403): void
    {
        try { $operation(); $this->fail('The unauthorized operation was accepted.'); }
        catch (HttpExceptionInterface $exception) { $this->assertSame($status, $exception->getStatusCode()); }
    }

    private function records(): array
    {
        $records = [];
        foreach (['study_loads', 'study_load_items', 'student_profiles', 'audit_logs'] as $table) {
            $records[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $records;
    }

    private function files(): array
    {
        $files = [];
        foreach (Storage::disk('local')->allFiles() as $path) $files[$path] = hash('sha256', Storage::disk('local')->get($path));
        ksort($files);
        return $files;
    }

    private function verifiedEnrollment(): StudyLoad
    {
        $load = StudyLoad::create(['student_user_id' => $this->student->id, 'academic_term_id' => $this->term->id,
            'program_code' => 'BSIT', 'program_name' => 'Existing approved program', 'year_level' => '3', 'section_code' => 'OLD',
            'enrollment_status' => 'officially_enrolled', 'verified_at' => now()->subDay(), 'source_reference' => 'Existing approved source',
            'enrollment_revision' => 7]);
        $load->items()->create(['class_offering_id' => $this->offering->id, 'enrollment_status' => 'enrolled']);
        return $load;
    }

    private function approvedFields(StudyLoad $load): array
    {
        return $load->fresh()->only(['student_user_id', 'academic_term_id', 'program_code', 'program_name', 'year_level',
            'section_code', 'enrollment_status', 'verified_at', 'source_reference', 'enrollment_revision']);
    }

    public function test_saved_draft_is_private_and_submission_does_not_create_verified_authority(): void
    {
        $saved = $this->service()->savedDraft($this->student);
        $this->assertSame('00123456', $saved['draft']['fields']['student_id']);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($this->draftPath())), $saved['draftRevision']);
        $other = $this->user('student', '00987654', 'Other Student');
        $this->assertSame(['draft' => null, 'draftRevision' => null], $this->service()->savedDraft($other));
        $load = $this->submit();
        $this->assertSame('pending', $load->submission_status);
        $this->assertSame('unverified', $load->enrollment_status);
        $this->assertNull($load->verified_at);
        $this->assertSame(0, $load->items()->count());
        $this->assertNull(StudyLoad::currentVerifiedForStudent($this->student));
        $this->assertDatabaseCount('student_profiles', 0);
        $this->assertFalse($load->verification_submission['draft']['verified']);
        $this->assertArrayNotHasKey('verification_submission', $load->toArray());
        $ciphertext = DB::table('study_loads')->where('id', $load->id)->value('verification_submission');
        $this->assertIsString($ciphertext);
        $this->assertStringNotContainsString($this->student->name, $ciphertext);
        $this->assertStringNotContainsString('00123456', $ciphertext);
        $this->assertCount(2, $this->files());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_pending_snapshot_does_not_follow_later_private_draft_edits(): void
    {
        $load = $this->submit();
        $snapshot = $load->verification_submission;
        $draft = $this->draft(); $draft['subjects'][0]['edp_code'] = '99999'; $this->saveDraft($draft);
        $review = $this->service()->review($this->admin, $load);
        $this->assertSame($snapshot, $review['snapshot']);
        $this->assertTrue($review['preview']['ready']);
        $this->assertSame([$this->offering->id], $review['preview']['class_offering_ids']);
        $this->assertSame('99999', $this->service()->savedDraft($this->student)['draft']['subjects'][0]['edp_code']);
    }

    public function test_stale_draft_and_duplicate_pending_submission_leave_no_new_source_files(): void
    {
        $revision = $this->saveDraft();
        $draft = $this->draft(); $draft['fields']['section'] = 'B'; $this->saveDraft($draft);
        $files = $this->files();
        $this->invalid(fn () => $this->submit(changes: ['draft_revision' => $revision]), 'draft_revision');
        $this->assertSame($files, $this->files());
        $this->assertDatabaseCount('study_loads', 0);
        $this->submit(); $records = $this->records(); $files = $this->files();
        $this->invalid(fn () => $this->submit(), 'draft');
        $this->assertSame($records, $this->records());
        $this->assertSame($files, $this->files());
    }

    public static function rejectedDrafts(): array
    {
        return array_map(fn ($kind) => [$kind], ['sample_flag', 'sample_text', 'truncated_flag', 'truncated_text',
            'verified', 'wrong_name', 'wrong_id', 'wrong_semester', 'wrong_year', 'missing_program', 'malformed', 'oversized']);
    }

    #[DataProvider('rejectedDrafts')]
    public function test_invalid_or_legacy_unsafe_draft_cannot_be_submitted(string $kind): void
    {
        $draft = $this->draft();
        if ($kind === 'sample_flag') $draft['is_sample'] = true;
        if ($kind === 'sample_text') { $draft['raw_text'] .= "\nFICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD"; unset($draft['truncated']); }
        if ($kind === 'truncated_flag') $draft['truncated'] = true;
        if ($kind === 'truncated_text') {
            unset($draft['truncated']);
            for ($i = 0; $i < 41; $i++) $draft['raw_text'] .= "\nEDP-".(100 + $i)." IT101 LEC 3 MWF 13:30-14:30 R-1\n";
        }
        if ($kind === 'verified') $draft['verified'] = true;
        if ($kind === 'wrong_name') $draft['fields']['student_name'] = 'Another Person';
        if ($kind === 'wrong_id') $draft['fields']['student_id'] = '00987654';
        if ($kind === 'wrong_semester') $draft['fields']['semester'] = '2nd Semester';
        if ($kind === 'wrong_year') $draft['fields']['school_year'] = '2025-2026';
        if ($kind === 'missing_program') $draft['fields']['program'] = '';
        $this->saveDraft($draft);
        if ($kind === 'malformed') Storage::disk('local')->put($this->draftPath(), '{broken');
        if ($kind === 'oversized') Storage::disk('local')->put($this->draftPath(), str_repeat('x', 262145));
        $files = $this->files();
        $this->invalid(fn () => $this->submit());
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertSame($files, $this->files());
    }

    public static function invalidTerms(): array { return [['inactive'], ['expired'], ['future'], ['ambiguous']]; }

    #[DataProvider('invalidTerms')]
    public function test_submission_requires_exactly_one_current_term(string $kind): void
    {
        if ($kind === 'inactive') $this->term->update(['is_active' => false]);
        if ($kind === 'expired') $this->term->update(['end_date' => now()->subDay()->toDateString()]);
        if ($kind === 'future') $this->term->update(['start_date' => now()->addDay()->toDateString()]);
        if ($kind === 'ambiguous') { $other = $this->term->replicate(); $other->term_name = 'Another current term'; $other->save(); }
        $files = $this->files();
        $this->invalid(fn () => $this->submit(), 'draft');
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertSame($files, $this->files());
    }

    public function test_unknown_catalog_row_can_be_submitted_but_not_approved(): void
    {
        $draft = $this->draft(); $draft['subjects'][0]['edp_code'] = '99999'; $this->saveDraft($draft);
        $load = $this->submit();
        $review = $this->service()->review($this->admin, $load);
        $this->assertFalse($review['preview']['ready']);
        $records = $this->records();
        $this->invalid(fn () => $this->service()->approve($this->admin, $load, ['submission_id' => $review['snapshot']['id'],
            'review_fingerprint' => str_repeat('a', 64), 'program_name' => 'Fictional program', 'source_reference' => 'Source',
            'verified' => true, 'restore_dropped_offering_ids' => []]), 'submission_id');
        $this->assertSame($records, $this->records());
    }

    public function test_submit_and_return_preserve_existing_verified_load_items_and_profile(): void
    {
        $existing = $this->verifiedEnrollment();
        $fields = $this->approvedFields($existing);
        $items = $existing->items()->get()->toArray();
        $load = $this->submit();
        $this->assertSame($existing->id, $load->id);
        $this->assertEquals($fields, $this->approvedFields($load));
        $this->service()->returnForCorrection($this->admin, $load, $this->returnInput($load));
        $this->assertSame('returned', $load->fresh()->submission_status);
        $this->assertEquals($fields, $this->approvedFields($load));
        $this->assertSame($items, $load->items()->get()->toArray());
        $this->assertSame($load->id, StudyLoad::currentVerifiedForStudent($this->student)->id);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_approval_uses_existing_matcher_and_enrollment_transaction(): void
    {
        $load = $this->submit(); $input = $this->approval($load);
        $saved = $this->service()->approve($this->admin, $load, $input);
        $this->assertSame('approved', $saved->submission_status);
        $this->assertSame('officially_enrolled', $saved->enrollment_status);
        $this->assertNotNull($saved->verified_at);
        $this->assertSame(2, $saved->enrollment_revision);
        $this->assertSame([$this->offering->id], $saved->items()->where('enrollment_status', 'enrolled')->pluck('class_offering_id')->all());
        $this->assertSame($this->admin->id, $saved->verification_submission['reviewed_by']);
        $this->assertSame($saved->id, StudyLoad::currentVerifiedForStudent($this->student)->id);
        $this->assertDatabaseHas('student_profiles', ['user_id' => $this->student->id, 'program_code' => 'BSIT']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'academic.study_load_approved']);
        $records = $this->records();
        $this->invalid(fn () => $this->service()->approve($this->admin, $load, $input), 'submission_id');
        $this->assertSame($records, $this->records());
    }

    public function test_return_then_resubmit_rejects_old_review_and_source_uuid(): void
    {
        $load = $this->submit(); $old = $this->approval($load); $oldReturn = $this->returnInput($load);
        $this->service()->returnForCorrection($this->admin, $load, $oldReturn);
        $this->invalid(fn () => $this->service()->approve($this->admin, $load, $old), 'submission_id');
        $new = $this->submit();
        $this->assertSame($load->id, $new->id);
        $this->assertNotSame($old['submission_id'], $new->verification_submission['id']);
        $records = $this->records();
        $this->invalid(fn () => $this->service()->returnForCorrection($this->admin, $load, $oldReturn), 'submission_id');
        $this->invalid(fn () => $this->service()->approve($this->admin, $load, $old), 'submission_id');
        $this->forbidden(fn () => $this->service()->document($this->student, $new, $old['submission_id']), 404);
        $this->assertSame($records, $this->records());
    }

    public function test_changed_catalog_after_review_cannot_commit_stale_matching_fingerprint(): void
    {
        $load = $this->submit(); $input = $this->approval($load);
        $this->offering->increment('schedule_revision');
        $records = $this->records();
        $this->invalid(fn () => $this->service()->approve($this->admin, $load, $input), 'submission_id');
        $this->assertSame($records, $this->records());
        $this->assertDatabaseCount('study_load_items', 0);
    }

    public static function changedSource(): array { return [['missing'], ['changed'], ['foreign_path']]; }

    #[DataProvider('changedSource')]
    public function test_missing_changed_or_foreign_source_never_verifies_enrollment(string $kind): void
    {
        $load = $this->submit(); $input = $this->approval($load); $snapshot = $load->verification_submission;
        if ($kind === 'missing') Storage::disk('local')->delete($snapshot['document']['path']);
        if ($kind === 'changed') Storage::disk('local')->put($snapshot['document']['path'], str_repeat('x', $snapshot['document']['size']));
        if ($kind === 'foreign_path') { $snapshot['document']['path'] = $this->draftPath(); $load->verification_submission = $snapshot; $load->save(); }
        $records = $this->records();
        $this->invalid(fn () => $this->service()->approve($this->admin, $load, $input), 'document');
        $this->invalid(fn () => $this->service()->document($this->student, $load, $snapshot['id']), 'document');
        $this->assertSame($records, $this->records());
        $this->assertDatabaseCount('study_load_items', 0);
        // A missing source can still be returned for correction without creating authority.
        $this->service()->returnForCorrection($this->admin, $load, $this->returnInput($load));
        $this->assertSame('returned', $load->fresh()->submission_status);
        $this->assertNull(StudyLoad::currentVerifiedForStudent($this->student));
    }

    public static function unauthorizedRoles(): array { return [['student'], ['faculty'], ['dean'], ['guidance_sao']]; }

    #[DataProvider('unauthorizedRoles')]
    public function test_only_admin_may_review_approve_or_return(string $role): void
    {
        $load = $this->submit(); $input = $this->approval($load);
        $actor = $role === 'student' ? $this->student : $this->user($role, 'ROLE-'.$role, 'Other Example');
        $records = $this->records();
        $this->forbidden(fn () => $this->service()->review($actor, $load));
        $this->forbidden(fn () => $this->service()->approve($actor, $load, $input));
        $this->forbidden(fn () => $this->service()->returnForCorrection($actor, $load, $this->returnInput($load)));
        $this->assertSame($records, $this->records());
    }

    public function test_source_is_available_only_to_owner_and_admin_with_current_uuid(): void
    {
        $load = $this->submit(); $snapshot = $load->verification_submission;
        $owner = $this->service()->document($this->student, $load, $snapshot['id']);
        $this->assertSame('image/png', $owner['mime']);
        $this->assertSame($snapshot['document']['sha256'], hash('sha256', $owner['content']));
        $this->assertSame($owner, $this->service()->document($this->admin, $load, $snapshot['id']));
        foreach (['student', 'faculty', 'dean', 'guidance_sao'] as $role) {
            $other = $this->user($role, 'PRIVATE-'.$role, 'Other Example');
            $this->forbidden(fn () => $this->service()->document($other, $load, $snapshot['id']));
        }
        $this->forbidden(fn () => $this->service()->document($this->admin, $load, (string) Str::uuid()), 404);
    }

    public static function staleActors(): array { return [['inactive'], ['role_changed'], ['deleted']]; }

    #[DataProvider('staleActors')]
    public function test_cached_student_and_admin_cannot_bypass_current_account_authority(string $kind): void
    {
        $load = $this->submit(); $input = $this->approval($load); $id = $load->verification_submission['id'];
        if ($kind === 'inactive') User::whereIn('id', [$this->student->id, $this->admin->id])->update(['account_status' => 'inactive']);
        if ($kind === 'role_changed') User::whereIn('id', [$this->student->id, $this->admin->id])->update(['role' => 'faculty']);
        if ($kind === 'deleted') User::whereIn('id', [$this->student->id, $this->admin->id])->update(['deleted_at' => now()]);
        $records = $this->records(); $files = $this->files();
        $this->forbidden(fn () => $this->service()->savedDraft($this->student));
        $this->forbidden(fn () => $this->submit());
        $this->forbidden(fn () => $this->service()->approve($this->admin, $load, $input));
        $this->forbidden(fn () => $this->service()->returnForCorrection($this->admin, $load, $this->returnInput($load)));
        $this->forbidden(fn () => $this->service()->document($this->student, $load, $id));
        $this->forbidden(fn () => $this->service()->document($this->admin, $load, $id));
        $this->assertSame($records, $this->records());
        $this->assertSame($files, $this->files());
    }

    public static function failingActions(): array { return [['submit'], ['approve'], ['return']]; }

    #[DataProvider('failingActions')]
    public function test_audit_failure_rolls_back_submission_or_decision_and_all_academic_changes(string $action): void
    {
        $load = $action === 'submit' ? null : $this->submit();
        $input = $action === 'approve' ? $this->approval($load) : null;
        $records = $this->records(); $files = $this->files();
        $realAudit = app(AuditService::class);
        $this->mock(AuditService::class, function ($mock) use ($realAudit, $action) {
            $mock->shouldReceive('log')->andReturnUsing(function (...$arguments) use ($realAudit, $action) {
                // Fail the final submission audit, after enrollment/items/profile were saved inside the outer transaction.
                if ($action === 'approve' && $arguments[0] === 'academic.enrollment_verified') return $realAudit->log(...$arguments);
                throw new \RuntimeException('Fictional audit outage');
            });
        });
        try {
            match ($action) {
                'submit' => $this->submit(),
                'approve' => $this->service()->approve($this->admin, $load, $input),
                'return' => $this->service()->returnForCorrection($this->admin, $load, $this->returnInput($load)),
            };
            $this->fail('Audit failure should roll back the operation.');
        } catch (\RuntimeException $exception) { $this->assertSame('Fictional audit outage', $exception->getMessage()); }
        $this->assertSame($records, $this->records());
        $this->assertSame($files, $this->files());
    }

    public static function postPreviewChanges(): array { return [['returned'], ['snapshot'], ['admin_inactive'], ['student_inactive']]; }

    #[DataProvider('postPreviewChanges')]
    public function test_locked_approval_rechecks_changes_after_its_initial_preview(string $kind): void
    {
        $load = $this->submit(); $input = $this->approval($load);
        $realMatcher = app(StudyLoadImportMatcher::class);
        $afterChange = null;
        $this->partialMock(StudyLoadImportMatcher::class, function ($mock) use ($realMatcher, $load, $kind, &$afterChange) {
            $mock->shouldReceive('preview')->once()->andReturnUsing(function ($student, $draft) use ($realMatcher, $load, $kind, &$afterChange) {
                $preview = $realMatcher->preview($student, $draft);
                if ($kind === 'returned') StudyLoad::whereKey($load->id)->update(['submission_status' => 'returned']);
                if ($kind === 'snapshot') {
                    $current = $load->fresh(); $snapshot = $current->verification_submission;
                    $snapshot['draft']['fields']['section'] = 'Changed after preview';
                    $current->verification_submission = $snapshot; $current->save();
                }
                if ($kind === 'admin_inactive') User::whereKey($this->admin->id)->update(['account_status' => 'inactive']);
                if ($kind === 'student_inactive') User::whereKey($this->student->id)->update(['account_status' => 'inactive']);
                $afterChange = $this->records();
                return $preview;
            });
        });
        $operation = fn () => $this->service()->approve($this->admin, $load, $input);
        if ($kind === 'admin_inactive') $this->forbidden($operation);
        else $this->invalid($operation, $kind === 'student_inactive' ? 'student_user_id' : 'submission_id');
        $this->assertNotNull($afterChange);
        $this->assertSame($afterChange, $this->records());
        $this->assertDatabaseCount('study_load_items', 0);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_actual_http_saved_draft_to_submission_to_admin_approval_flow(): void
    {
        $this->asActor($this->student);
        $draft = $this->draft();
        unset($draft['saved_at'], $draft['verified']);
        $this->postJson(route('student.study-load.ocr.draft'), $draft + ['review_confirmed' => true])->assertOk();
        $saved = $this->service()->savedDraft($this->student);
        $this->get(route('student.study-load'))->assertOk()->assertViewHas('draft', fn ($value) => $value['fields']['student_id'] === '00123456')
            ->assertViewHas('studyLoad', null)->assertSee('Submit for verification');
        $this->post(route('student.study-load.submissions.store'), ['draft_revision' => $saved['draftRevision'], 'review_confirmed' => true,
            'document' => UploadedFile::fake()->image('student-study-load.png', 80, 80)])->assertRedirect(route('student.study-load'));
        $load = StudyLoad::sole();
        $this->get(route('student.study-load'))->assertOk()->assertViewHas('studyLoad', null)
            ->assertViewHas('submissions', fn ($items) => $items->count() === 1 && $items->first()->submission_status === 'pending');
        $this->asActor($this->admin);
        $this->get(route('admin.study-load.submissions.index'))->assertOk()->assertSee($this->student->name);
        $this->get(route('admin.study-load.submissions.show', $load))->assertOk()->assertViewHas('preview', fn ($preview) => $preview['ready']);
        $this->post(route('admin.study-load.submissions.approve', $load), $this->approval($load))
            ->assertRedirect(route('admin.study-load.submissions.show', $load));
        $this->asActor($this->student);
        $this->get(route('student.study-load'))->assertOk()->assertViewHas('studyLoad', fn ($verified) => $verified?->id === $load->id);
        $this->assertSame('approved', $load->fresh()->submission_status);
    }

    public function test_http_source_download_and_queue_enforce_role_and_ownership_privacy(): void
    {
        $load = $this->submit();
        $snapshot = $load->verification_submission;
        $url = route('study-load.submissions.document', [$load, $snapshot['id']]);
        $this->asActor($this->student)->get($url)->assertOk()->assertDownload('study-load.png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->asActor($this->admin)->get($url)->assertOk();
        foreach (['student', 'faculty', 'dean', 'guidance_sao'] as $role) {
            $other = $this->user($role, 'HTTP-'.$role, 'Other HTTP Example');
            $this->asActor($other)->get($url)->assertForbidden();
            $this->get(route('admin.study-load.submissions.index'))->assertForbidden();
            $this->get(route('admin.study-load.submissions.show', $load))->assertForbidden();
            if ($role === 'student') {
                $this->get(route('student.study-load'))->assertOk()->assertDontSee($this->student->name)
                    ->assertViewHas('draft', null)->assertViewHas('submissions', fn ($items) => $items->isEmpty());
            }
        }
        auth()->logout(); $this->flushSession();
        $this->get($url)->assertRedirect(route('login'));
        $this->get(route('admin.study-load.submissions.index'))->assertRedirect(route('login'));
    }

    public function test_http_return_requires_notes_then_displays_them_to_owner_only(): void
    {
        $load = $this->submit(); $input = $this->returnInput($load);
        $this->asActor($this->admin)->postJson(route('admin.study-load.submissions.return', $load), $input)
            ->assertRedirect(route('admin.study-load.submissions.show', $load));
        $this->asActor($this->student)->get(route('student.study-load'))->assertOk()->assertSee($input['review_notes']);
        $this->assertNull(StudyLoad::currentVerifiedForStudent($this->student));
        $new = $this->submit();
        $this->asActor($this->admin)->from(route('admin.study-load.submissions.show', $new))
            ->post(route('admin.study-load.submissions.return', $new),
                ['submission_id' => $new->verification_submission['id'], 'review_notes' => ' '])
            ->assertRedirect(route('admin.study-load.submissions.show', $new))->assertSessionHasErrors('review_notes');
        $this->assertSame('pending', $new->fresh()->submission_status);
    }

    public function test_pdf_original_is_stored_and_downloaded_byte_for_byte_without_becoming_public(): void
    {
        $bytes = file_get_contents(base_path('tests/Fixtures/samples/study-load-two-pages.pdf'));
        $this->assertIsString($bytes);
        $saved = $this->service()->savedDraft($this->student);
        $load = $this->service()->submit($this->student, ['draft_revision' => $saved['draftRevision'], 'review_confirmed' => true],
            UploadedFile::fake()->createWithContent('study-load.pdf', $bytes));
        $snapshot = $load->verification_submission;
        $file = $this->service()->document($this->student, $load, $snapshot['id']);
        $this->assertSame('application/pdf', $file['mime']);
        $this->assertSame($bytes, $file['content']);
        $this->assertSame('pending', $load->submission_status);
        $this->assertNull($load->verified_at);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public static function invalidDocuments(): array { return [['html'], ['fake_image'], ['oversized']]; }

    #[DataProvider('invalidDocuments')]
    public function test_invalid_original_document_rejected_before_any_submission_is_created(string $kind): void
    {
        $file = match ($kind) {
            'html' => UploadedFile::fake()->createWithContent('load.html', '<html><script>alert(1)</script></html>'),
            'fake_image' => UploadedFile::fake()->createWithContent('load.png', 'not a real image'),
            'oversized' => UploadedFile::fake()->create('load.pdf', 8193, 'application/pdf'),
        };
        $saved = $this->service()->savedDraft($this->student);
        $files = $this->files();
        $this->invalid(fn () => $this->service()->submit($this->student,
            ['draft_revision' => $saved['draftRevision'], 'review_confirmed' => true], $file), 'document');
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertSame($files, $this->files());
    }

    public static function savedUnsafeFlags(): array { return [['declared_truncated'], ['raw_truncated'], ['raw_sample']]; }

    #[DataProvider('savedUnsafeFlags')]
    public function test_ocr_save_preserves_or_recovers_safety_flags_before_submission(string $kind): void
    {
        $draft = $this->draft(); unset($draft['saved_at'], $draft['verified']);
        $flag = $kind === 'raw_sample' ? 'is_sample' : 'truncated';
        if ($kind === 'declared_truncated') $draft['truncated'] = true;
        if ($kind === 'raw_sample') $draft['raw_text'] .= "\nFICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD";
        if ($kind === 'raw_truncated') {
            for ($i = 0; $i < 41; $i++) $draft['raw_text'] .= "\nEDP-".(100 + $i)." IT101 LEC 3 MWF 13:30-14:30 R-1\n";
        }
        $this->asActor($this->student)->postJson(route('student.study-load.ocr.draft'), $draft + ['review_confirmed' => true])
            ->assertOk()->assertJsonPath('draft.'.$flag, true);
        $stored = json_decode(Storage::disk('local')->get($this->draftPath()), true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($stored[$flag]);
        $this->assertTrue($this->service()->savedDraft($this->student)['draft'][$flag]);
        $this->invalid(fn () => $this->submit(), 'draft');
        $this->assertDatabaseCount('study_loads', 0);
    }

    public function test_submission_migration_rollback_refuses_to_discard_pending_or_reviewed_data(): void
    {
        $load = $this->submit(); $records = $this->records();
        $migration = require database_path('migrations/2026_10_21_000120_add_study_load_submissions.php');
        try { $migration->down(); $this->fail('Rollback discarded a submitted document reference.'); }
        catch (\RuntimeException $exception) { $this->assertStringContainsString('must be preserved', $exception->getMessage()); }
        $this->assertTrue(Schema::hasColumn('study_loads', 'verification_submission'));
        $this->assertSame($records, $this->records());
        $this->service()->returnForCorrection($this->admin, $load, $this->returnInput($load));
        $records = $this->records();
        try { $migration->down(); $this->fail('Rollback discarded reviewed submission history.'); }
        catch (\RuntimeException $exception) { $this->assertStringContainsString('must be preserved', $exception->getMessage()); }
        $this->assertSame($records, $this->records());
    }

    public function test_clean_migration_rollback_preserves_existing_verified_enrollment(): void
    {
        $load = $this->verifiedEnrollment(); $fields = $this->approvedFields($load); $items = $load->items()->get()->toArray();
        $migration = require database_path('migrations/2026_10_21_000120_add_study_load_submissions.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('study_loads', 'verification_submission'));
        $this->assertFalse(Schema::hasColumn('study_loads', 'submission_status'));
        $this->assertEquals($fields, $this->approvedFields($load));
        $this->assertSame($items, $load->items()->get()->toArray());
    }
}
