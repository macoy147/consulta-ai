<?php

namespace Tests\Feature;

use App\Models\CaseEvent;
use App\Models\AppointmentSchedule;
use App\Support\CaseAccess;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\Referral;
use App\Models\User;
use App\Services\AuditService;
use App\Services\CaseLifecycleService;
use App\Services\ConsultationRequestService;
use App\Services\DeanIntakeReviewService;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DeanIntakeReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $dean;
    private User $student;
    private ConsultationRequest $record;
    private ConsultationCase $case;
    private DeanIntakeReviewService $reviews;

    protected function setUp(): void
    {
        if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('DB_DATABASE') !== ':memory:') {
            throw new \RuntimeException('This suite requires a guarded private in-memory runtime.');
        }
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 04:00:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        $this->dean = User::where('email', 'dean@consulta.ai')->firstOrFail();
        $this->student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $this->record = $this->submit();
        $this->case = $this->record->consultationCase;
        $this->reviews = app(DeanIntakeReviewService::class);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_actual_urgent_intake_requires_review_before_ordinary_state_progression(): void
    {
        $this->assertNull($this->record->priority);
        $this->assertSame('Urgent', $this->record->triageLog->suggested_priority);
        $this->assertSame($this->dean->id, $this->case->assigned_user_id);
        $before = $this->snapshot();
        try {
            $this->advance();
            $this->fail('Pending review must prevent ordinary initial progression.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('case_status', $error->errors());
        }
        $this->assertSame($before, $this->snapshot());
        $this->reviews->review($this->case, $this->dean, $this->payload());
        $this->assertSame('submitted', $this->record->fresh()->request_status);
        $this->assertSame('open', $this->case->fresh()->case_status);
        $this->assertSame('accepted', $this->record->fresh()->triageLog->review_status);
        $this->assertSame($this->dean->id, $this->record->fresh()->reviewed_by);
        $this->advance();
        $this->assertSame('in_progress', $this->case->fresh()->case_status);
    }

    public function test_override_synchronizes_priority_and_records_old_new_facts_without_rerouting(): void
    {
        $category = $this->record->triageLog->suggested_category_id;
        $this->reviews->review($this->case, $this->dean,
            $this->payload(['decision' => 'modified', 'priority' => 'High', 'review_notes' => 'Fictional owner reviewed the current urgency.']));
        $record = $this->record->fresh();
        $case = $this->case->fresh();
        $this->assertSame('High', $record->priority);
        $this->assertSame('High', $case->priority);
        $this->assertSame('Urgent', $record->triageLog->suggested_priority);
        $this->assertSame('modified', $record->triageLog->review_status);
        $this->assertSame($category, $record->concern_category_id);
        $this->assertSame($this->dean->id, $record->assigned_faculty_id);
        $this->assertSame($this->dean->id, $case->assigned_user_id);
        $event = CaseEvent::where('consultation_case_id', $case->id)->where('event_type', 'assessment_modified')->sole();
        $this->assertSame('case_team', $event->visibility_scope);
        $this->assertNull(data_get($event->metadata, 'assessment_review.before.request_priority'));
        $this->assertSame('High', data_get($event->metadata, 'assessment_review.after.request_priority'));
        $this->assertSame('High', data_get($event->metadata, 'assessment_review.after.case_priority'));
        $this->assertSame($this->dean->id, data_get($event->metadata, 'assessment_review.after.reviewed_by'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'case.assessment_modified', 'subject_id' => $case->id]);
    }

    public function test_only_owner_page_shows_review_and_http_save_records_the_explicit_decision(): void
    {
        $this->actingAs($this->dean)->get(route('dean.cases.show', $this->case))->assertOk()
            ->assertSee('id="assessment-review"', false)->assertSee('Pending review')->assertSee('Save review');
        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertDontSee('id="assessment-review"', false);
        $this->actingAs($this->dean)->post(route('dean.cases.assessment.review', $this->case), $this->payload())
            ->assertRedirect(route('dean.cases.show', $this->case))->assertSessionHasNoErrors();
        $this->get(route('dean.cases.show', $this->case))->assertOk()->assertDontSee('id="assessment-review"', false);
        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertDontSee('Dean accepted the policy category and suggested priority.');
    }

    public function test_new_endpoint_keeps_existing_role_boundary(): void
    {
        $payload = $this->payload();
        $before = $this->snapshot();
        foreach (['student', 'faculty', 'guidance', 'admin'] as $role) {
            $this->actingAs(User::where('email', $role.'@consulta.ai')->firstOrFail())
                ->post(route('dean.cases.assessment.review', $this->case), $payload)->assertForbidden();
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_validation_redirect_preserves_valid_decision_and_priority_but_refreshes_revision(): void
    {
        $payload = $this->payload(['decision' => 'modified', 'priority' => 'Normal', 'review_notes' => 'bad',
            'form_context' => 'dean-assessment-review']);
        $this->actingAs($this->dean)->from(route('dean.cases.show', $this->case))
            ->post(route('dean.cases.assessment.review', $this->case), $payload)
            ->assertRedirect(route('dean.cases.show', $this->case))->assertSessionHasErrors('review_notes');
        $this->case->update(['priority' => 'High']);
        $current = $this->payload();
        $this->assertNotSame($payload['assessment_revision'], $current['assessment_revision']);
        $this->get(route('dean.cases.show', $this->case))->assertOk()
            ->assertSee('value="modified" selected', false)->assertSee('value="Normal" selected', false)
            ->assertSee('name="assessment_revision" value="'.$current['assessment_revision'].'"', false)
            ->assertDontSee('name="assessment_revision" value="'.$payload['assessment_revision'].'"', false);
        $this->assertNull($this->record->fresh()->reviewed_at);
    }

    public function test_acceptance_cannot_change_priority_and_override_requires_a_reason(): void
    {
        foreach ([['priority' => 'Low'], ['decision' => 'modified', 'priority' => 'High', 'review_notes' => null]] as $changes) {
            $before = $this->snapshot();
            try {
                $this->reviews->review($this->case, $this->dean, $this->payload($changes));
                $this->fail('Invalid review must fail.');
            } catch (ValidationException) {
                $this->assertSame($before, $this->snapshot());
            }
        }
    }

    public function test_duplicate_and_changed_revision_cannot_overwrite_a_recorded_decision(): void
    {
        $payload = $this->payload();
        $this->case->update(['priority' => 'High']);
        $this->refused(fn () => $this->reviews->review($this->case->fresh(), $this->dean, $payload), 409);
        $this->reviews->review($this->case->fresh(), $this->dean, $this->payload());
        $this->refused(fn () => $this->reviews->review($this->case->fresh(), $this->dean, $payload), 409);
    }

    public static function unauthorizedRoles(): array
    {
        return [['student'], ['faculty'], ['guidance'], ['admin']];
    }

    #[DataProvider('unauthorizedRoles')]
    public function test_non_owner_roles_have_no_assessment_edit_authority(string $role): void
    {
        $actor = User::where('email', $role.'@consulta.ai')->firstOrFail();
        $this->assertNull($this->reviews->forCase($this->case, $actor));
        $payload = $this->payload();
        $this->refused(fn () => $this->reviews->review($this->case, $actor, $payload), 403);
    }

    public function test_other_dean_and_referral_recipient_cannot_review_the_origin_assessment(): void
    {
        $other = $this->dean->replicate();
        $other->fill(['email' => 'other-dean@example.test', 'institutional_id' => 'FICTIONAL-D-2'])->save();
        $payload = $this->payload();
        $this->refused(fn () => $this->reviews->review($this->case, $other, $payload), 403);
        Referral::create(['referral_number' => 'FICTIONAL-REFERRAL', 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->dean->id, 'target_role' => User::ROLE_DEAN, 'target_user_id' => $other->id,
            'reason' => 'Fictional requested office support.', 'minimum_necessary_summary' => 'Fictional minimum context.',
            'status' => 'accepted', 'referred_at' => now()]);
        $this->assertNull($this->reviews->forCase($this->case->fresh(), $other));
        $this->refused(fn () => $this->reviews->review($this->case, $other, $payload), 403);
    }

    public function test_cached_actor_cannot_review_after_deactivation_or_reassignment(): void
    {
        $payload = $this->payload();
        User::whereKey($this->dean->id)->update(['account_status' => 'inactive']);
        $this->refused(fn () => $this->reviews->review($this->case, $this->dean, $payload), 403);
        User::whereKey($this->dean->id)->update(['account_status' => 'active']);
        $other = $this->dean->replicate();
        $other->fill(['email' => 'replacement-dean@example.test', 'institutional_id' => 'FICTIONAL-D-3'])->save();
        $this->record->update(['assigned_faculty_id' => $other->id]);
        $this->case->update(['assigned_user_id' => $other->id]);
        $this->refused(fn () => $this->reviews->review($this->case, $this->dean, $payload), 403);
    }

    public static function staleIntakeStates(): array
    {
        return [['terminal'], ['request already reviewed'], ['assessment already reviewed'], ['missing assessment'], ['different request status']];
    }

    #[DataProvider('staleIntakeStates')]
    public function test_non_initial_or_inconsistent_state_is_not_silently_reconciled(string $state): void
    {
        $payload = $this->payload();
        match ($state) {
            'terminal' => $this->case->update(['case_status' => 'closed', 'closed_at' => now()]),
            'request already reviewed' => $this->record->update(['reviewed_at' => now(), 'reviewed_by' => $this->dean->id]),
            'assessment already reviewed' => $this->record->triageLog->update(['reviewed_at' => now(), 'reviewed_by' => $this->dean->id]),
            'missing assessment' => $this->record->triageLog->delete(),
            default => $this->record->update(['request_status' => 'faculty_review']),
        };
        $this->refused(fn () => $this->reviews->review($this->case->fresh(), $this->dean, $payload), 409);
    }

    public function test_audit_failure_rolls_back_all_review_fields_and_event(): void
    {
        $payload = $this->payload();
        $before = $this->snapshot();
        $audit = \Mockery::mock(AuditService::class);
        $audit->shouldReceive('log')->once()->andThrow(new \RuntimeException('Fictional audit failure'));
        $this->app->instance(AuditService::class, $audit);
        try {
            $this->reviews->review($this->case, $this->dean, $payload);
            $this->fail('The entire review must roll back.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Fictional audit failure', $error->getMessage());
            $this->assertSame($before, $this->snapshot());
        }
    }

    public function test_manual_case_without_assessment_remains_usable(): void
    {
        // A manual legacy case has no automated-origin marker or assessment.
        $manual = $this->record->replicate();
        $manual->forceFill(['request_number' => 'CR-MANUAL-FIXTURE', 'initiation_source' => null, 'initiated_by' => null, 'priority' => 'Normal'])->save();
        $case = $this->case->replicate();
        $case->forceFill(['case_number' => 'CASE-MANUAL-FIXTURE', 'consultation_request_id' => $manual->id, 'priority' => 'Normal'])->save();
        $this->record = $manual; $this->case = $case;
        $this->advance();
        $this->assertSame('in_progress', $this->case->fresh()->case_status);
    }

    public static function legacyInconsistencies(): array
    {
        return [['request reviewed date'], ['request reviewer'], ['assessment reviewed date'], ['assessment reviewer'],
            ['request category'], ['suggested category'], ['invalid suggestion'], ['assignee mismatch']];
    }

    #[DataProvider('legacyInconsistencies')]
    public function test_inconsistent_pending_record_blocks_progression_without_reconciliation(string $state): void
    {
        $academic = ConcernCategory::where('category_code', 'subject_consultation')->value('id');
        match ($state) {
            'request reviewed date' => $this->record->update(['reviewed_at' => now()]),
            'request reviewer' => $this->record->update(['reviewed_by' => $this->dean->id]),
            'assessment reviewed date' => $this->record->triageLog->update(['reviewed_at' => now()]),
            'assessment reviewer' => $this->record->triageLog->update(['reviewed_by' => $this->dean->id]),
            'request category' => $this->record->update(['concern_category_id' => $academic]),
            'suggested category' => $this->record->triageLog->update(['suggested_category_id' => $academic]),
            'invalid suggestion' => $this->record->triageLog->update(['suggested_priority' => 'Legacy unknown']),
            default => $this->record->update(['assigned_faculty_id' => User::where('email', 'faculty@consulta.ai')->value('id')]),
        };
        $this->assertNull($this->reviews->forCase($this->case->fresh(), $this->dean));
        $requestBefore = $this->record->fresh()->getAttributes();
        $assessmentBefore = $this->record->fresh()->triageLog->getAttributes();
        $ownerBefore = [$this->case->fresh()->assigned_user_id, $this->case->fresh()->assigned_role];
        try { $this->advance(); $this->fail('Pending assessment must block progression.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('case_status', $error->errors()); }
        catch (HttpException $error) { $this->assertSame(403, $error->getStatusCode()); }
        $this->assertSame('open', $this->case->fresh()->case_status);
        $this->assertSame($requestBefore, $this->record->fresh()->getAttributes());
        $this->assertSame($assessmentBefore, $this->record->fresh()->triageLog->getAttributes());
        $this->assertSame($ownerBefore, [$this->case->fresh()->assigned_user_id, $this->case->fresh()->assigned_role]);
        $this->assertSame(0, CaseEvent::where('consultation_case_id', $this->case->id)->whereIn('event_type', ['assessment_accepted', 'assessment_modified'])->count());
    }

    public static function staleOwnerChanges(): array
    {
        return [['inactive'], [User::ROLE_FACULTY]];
    }

    #[DataProvider('staleOwnerChanges')]
    public function test_stale_owner_cannot_use_legacy_exemption_to_progress_a_valid_pending_intake(string $value): void
    {
        $column = $value === 'inactive' ? 'account_status' : 'role';
        User::whereKey($this->dean->id)->update([$column => $value]);
        $this->refused(fn () => $this->advance(), 403);
    }

    public function test_pending_assessment_allows_private_documentation_and_explicit_safety_handoff(): void
    {
        $this->actingAs($this->dean)->post(route('workflow.cases.notes.store', $this->case), [
            'note_type' => 'general', 'visibility_scope' => 'restricted', 'title' => 'Fictional private note',
            'content' => 'Fictional preparatory documentation before the intake decision.',
        ])->assertSessionHasNoErrors();
        $recipient = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        $this->post(route('workflow.cases.referrals.store', $this->case), [
            'target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $recipient->id,
            'reason' => 'Fictional responsibility review requested.', 'minimum_necessary_summary' => 'Fictional minimum context.',
            'safety_exception' => true, 'safety_reason' => 'Fictional immediate safety handoff is necessary.',
            'safety_procedure' => 'Fictional institutional procedure S-1', 'assessment_revision' => $this->assessmentRevision($this->record),
        ])->assertSessionHasNoErrors();
        $this->assertSame('referred', $this->case->fresh()->case_status);
        $this->assertSame('pending', $this->record->fresh()->triageLog->review_status);
        $this->assertNull($this->record->fresh()->reviewed_at);
        $referral = $this->case->referrals()->sole();
        $this->actingAs($recipient)->patch(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $referral->fresh()->status);
    }

    public function test_faculty_rejection_keeps_its_existing_reasoned_disposition(): void
    {
        $record = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail();
        $this->actingAs($record->faculty)->post(route('faculty.requests.reject', $record), ['assessment_revision' => $this->assessmentRevision($record),
            'reason' => 'Fictional reason for declining this request.', 'clarification_id' => 0, 'clarification_revision' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $record->fresh()->request_status);
        $this->assertNotNull($record->fresh()->reviewed_at);
    }

    public function test_staff_queue_prioritizes_active_urgent_without_expanding_visibility(): void
    {
        $normal = $this->submit('Fictional routine policy request', 'I request a fictional policy exception review.')->consultationCase;
        $terminal = $this->submit()->consultationCase;
        $terminal->update(['case_status' => 'closed', 'closed_at' => now()]);
        $this->case->update(['opened_at' => now()->subDays(3)]);
        $normal->update(['priority' => 'Normal', 'opened_at' => now()]);
        $terminal->update(['opened_at' => now()->addMinute()]);
        $this->actingAs($this->dean)->get(route('dean.cases.index'))->assertOk()
            ->assertViewHas('cases', function ($cases) use ($normal, $terminal) {
                $ids = $cases->pluck('id')->all();
                $this->assertLessThan(array_search($normal->id, $ids), array_search($this->case->id, $ids));
                $this->assertLessThan(array_search($terminal->id, $ids), array_search($normal->id, $ids));
                $facultyCase = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail()->consultationCase;
                $this->assertContains($facultyCase->id, $ids);
                return $cases->every(fn ($case) => CaseAccess::canViewFull($case, $this->dean));
            });
        $this->actingAs($this->student)->get(route('student.cases.index'))->assertOk()
            ->assertViewHas('cases', fn ($cases) => $cases->first()->id === $terminal->id);
    }


    public function test_same_department_manager_cannot_bypass_owner_review_by_any_generic_status(): void
    {
        $other = $this->otherDean();
        $this->assertTrue(CaseAccess::canManage($this->case, $other));
        $this->actingAs($other)->get(route('dean.cases.show', $this->case))->assertOk()
            ->assertDontSee('id="assessment-review"', false);
        $this->post(route('dean.cases.assessment.review', $this->case), $this->payload())->assertForbidden();
        foreach (['open', 'in_progress', 'awaiting_student', 'resolved', 'closed', 'rejected'] as $status) {
            $before = $this->snapshot();
            try {
                app(CaseLifecycleService::class)->updateCase($this->case->fresh(), $other, $status,
                    'Fictional generic case action.', 0, 0);
                $this->fail('Department management cannot bypass the assigned owner review.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('case_status', $error->errors());
                $this->assertSame($before, $this->snapshot());
            }
        }
        $this->reviews->review($this->case, $this->dean, $this->payload());
        $this->advance($other);
        $this->assertSame('in_progress', $this->case->fresh()->case_status);
        $this->assertSame($this->dean->id, $this->record->fresh()->reviewed_by);
    }

    public function test_nonowner_http_status_is_blocked_without_writes(): void
    {
        $other = $this->otherDean();
        $before = $this->snapshot();
        $this->actingAs($other)->from(route('dean.cases.show', $this->case))
            ->patch(route('workflow.cases.update', $this->case), ['case_status' => 'in_progress',
                'current_appointment_id' => 0, 'appointment_revision' => 0])
            ->assertSessionHasErrors('case_status');
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('staleOwnerChanges')]
    public function test_pending_owner_account_change_does_not_allow_another_manager_to_skip_review(string $value): void
    {
        $other = $this->otherDean();
        $column = $value === 'inactive' ? 'account_status' : 'role';
        User::whereKey($this->dean->id)->update([$column => $value]);
        $this->refused(fn () => $this->advance($other), 403);
    }

    public function test_deleted_owner_cannot_review_or_advance_a_cached_intake(): void
    {
        $payload = $this->payload();
        $this->dean->delete();
        $this->assertNull($this->reviews->forCase($this->case, $this->dean));
        $this->refused(fn () => $this->reviews->review($this->case, $this->dean, $payload), 403);
        $this->refused(fn () => $this->advance(), 403);
    }

    public function test_cached_owner_role_change_removes_review_authority_without_writes(): void
    {
        $payload = $this->payload();
        User::whereKey($this->dean->id)->update(['role' => User::ROLE_FACULTY]);
        $this->assertNull($this->reviews->forCase($this->case, $this->dean));
        $this->refused(fn () => $this->reviews->review($this->case, $this->dean, $payload), 403);
    }

    public function test_department_changes_never_grant_review_to_a_nonowner(): void
    {
        $other = $this->otherDean();
        $payload = $this->payload();
        User::whereKey($other->id)->update(['department_name' => 'Fictional unrelated department']);
        $this->assertNull($this->reviews->forCase($this->case, $other));
        $this->refused(fn () => $this->reviews->review($this->case, $other, $payload), 403);
        $this->actingAs($other->fresh())->get(route('dean.cases.show', $this->case))->assertForbidden();
        $this->post(route('dean.cases.assessment.review', $this->case), $payload)->assertForbidden();
        // Exact ownership retains the existing CaseAccess authority after a department change.
        User::whereKey($this->dean->id)->update(['department_name' => 'Fictional changed department']);
        $this->reviews->review($this->case, $this->dean, $payload);
        $this->assertSame('accepted', $this->record->fresh()->triageLog->review_status);
    }

    public function test_referral_only_dean_sees_no_intake_controls_or_private_review_reason(): void
    {
        $recipient = $this->otherDean('Fictional unrelated department');
        $payload = $this->payload(['decision' => 'modified', 'priority' => 'High',
            'review_notes' => 'Fictional private assessment review marker.']);
        $this->reviews->review($this->case, $this->dean, $payload);
        Referral::create(['referral_number' => 'FICTIONAL-DEAN-LIMITED', 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->dean->id, 'target_role' => User::ROLE_DEAN, 'target_user_id' => $recipient->id,
            'reason' => 'Fictional limited referral.', 'minimum_necessary_summary' => 'Fictional minimum context.',
            'status' => 'accepted', 'referred_at' => now()]);
        $this->assertFalse(CaseAccess::canViewFull($this->case, $recipient));
        $this->actingAs($recipient)->get(route('dean.cases.show', $this->case))->assertOk()
            ->assertDontSee('id="assessment-review"', false)->assertDontSee('Fictional private assessment review marker.');
        $this->post(route('dean.cases.assessment.review', $this->case), $payload)->assertForbidden();
        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertDontSee('Fictional private assessment review marker.');
    }

    public function test_department_visible_faculty_case_is_outside_dean_intake_review(): void
    {
        $facultyCase = ConsultationRequest::where('request_number', 'CR-DEMO-001')->firstOrFail()->consultationCase;
        $this->assertTrue(CaseAccess::canViewFull($facultyCase, $this->dean));
        $this->assertNull($this->reviews->forCase($facultyCase, $this->dean));
        $this->actingAs($this->dean)->post(route('dean.cases.assessment.review', $facultyCase), $this->payload())->assertForbidden();
    }

    public function test_existing_appointment_history_does_not_bypass_pending_review(): void
    {
        $payload = $this->payload();
        $meeting = AppointmentSchedule::create(['consultation_case_id' => $this->case->id,
            'student_id' => $this->student->id, 'provider_user_id' => $this->dean->id, 'proposed_by' => $this->dean->id,
            'scheduled_start' => now()->subHours(2), 'scheduled_end' => now()->subHour(),
            'mode' => 'Face-to-face', 'location_or_link' => 'Fictional office',
            'status' => 'completed', 'completed_at' => now()->subHour()]);
        $this->case->update(['current_appointment_id' => $meeting->id]);
        $this->assertNotNull($this->reviews->forCase($this->case->fresh(), $this->dean));
        $this->refused(fn () => $this->reviews->review($this->case, $this->dean, $payload), 409);
        try { app(CaseLifecycleService::class)->updateCase($this->case->fresh(), $this->dean, 'in_progress', null, $meeting->revision, $meeting->id); $this->fail('Pending assessment cannot progress.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('case_status', $error->errors()); }
        $this->assertSame('pending', $this->record->fresh()->triageLog->review_status);
        $this->assertNull($this->record->fresh()->reviewed_at);
    }

    public function test_resolved_referral_history_still_requires_owner_validation(): void
    {
        $payload = $this->payload();
        $recipient = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        Referral::create(['referral_number' => 'FICTIONAL-DEAN-HISTORY', 'consultation_case_id' => $this->case->id,
            'referred_by' => $this->dean->id, 'target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $recipient->id,
            'reason' => 'Fictional completed office support.', 'minimum_necessary_summary' => 'Fictional minimum context.',
            'status' => 'resolved', 'referred_at' => now()->subDay()]);
        $this->assertNotNull($this->reviews->forCase($this->case->fresh(), $this->dean));
        $this->refused(fn () => $this->reviews->review($this->case, $this->dean, $payload), 409);
        try { $this->advance(); $this->fail('Pending assessment cannot progress.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('case_status', $error->errors()); }
        $this->assertSame('pending', $this->record->fresh()->triageLog->review_status);
        $this->assertNull($this->record->fresh()->reviewed_at);
    }

    private function otherDean(?string $department = null): User
    {
        $other = $this->dean->replicate();
        $other->fill(['email' => 'fictional-other-dean@example.test', 'institutional_id' => 'FICTIONAL-DEAN-2',
            'department_name' => $department ?? $this->dean->department_name])->save();
        return $other;
    }

    private function submit(string $title = 'Fictional emergency policy exception', string $description = 'This is a fictional emergency policy exception intake for workflow testing.'): ConsultationRequest
    {
        return app(ConsultationRequestService::class)->submit($this->student, [
            'concern_title' => $title, 'concern_description' => $description,
            'preferred_mode' => 'Either', 'privacy_acknowledgment' => '1',
        ]);
    }

    private function payload(array $changes = []): array
    {
        $context = $this->reviews->forCase($this->case->fresh(), $this->dean);
        $this->assertNotNull($context);
        return array_replace(['decision' => 'accepted', 'priority' => $context['assessment']->suggested_priority,
            'assessment_revision' => $context['revision']], $changes);
    }

    private function advance(?User $actor = null): void
    {
        app(CaseLifecycleService::class)->updateCase($this->case->fresh(), $actor ?? $this->dean, 'in_progress', null, 0, 0);
    }

    private function refused(callable $action, int $status): void
    {
        $before = $this->snapshot();
        try {
            $action();
            $this->fail('This action must be refused.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
            $this->assertSame($before, $this->snapshot());
        }
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(),
            ['consultation_requests', 'consultation_cases', 'ai_assessments', 'case_events', 'audit_logs', 'system_notifications']);
    }
}
