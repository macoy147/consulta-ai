<?php

namespace Tests\Feature;

use App\Models\{AppointmentSchedule, CaseEvent, ConcernCategory, ConsultationCase, OfficeCaseRecord, Referral, SystemNotification, User};
use App\Services\OfficeRecordService;
use Carbon\Carbon;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OfficeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private User $dean;
    private User $guidance;
    private ConsultationCase $case;
    private OfficeRecordService $office;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // September 20 in Manila while the UTC date is still September 19.
        $this->travelTo(Carbon::parse('2026-09-19 16:05:00', 'UTC'));
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student', 'faculty', 'dean', 'guidance'] as $role) {
            $this->{$role} = User::where('email', $role.'@consulta.ai')->firstOrFail();
        }
        $this->case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
        $this->office = app(OfficeRecordService::class);
    }

    #[DataProvider('unfinishedClosures')]
    public function test_unfinished_office_work_blocks_every_terminal_case_transition(string $recordStatus, string $caseStatus): void
    {
        $this->giveCaseToGuidance();
        $record = $this->guidanceRecord($recordStatus);
        $caseBefore = $this->case->fresh()->getAttributes();
        $eventsBefore = CaseEvent::count();
        $noticesBefore = SystemNotification::count();

        $this->actingAs($this->guidance)->patch(route('workflow.cases.update', $this->case), [
            'case_status' => $caseStatus, 'resolution_summary' => 'All case work has been completed.', 'appointment_revision' => 0, 'current_appointment_id' => 0,
        ])->assertSessionHasErrors(['case_status' => 'Complete or cancel outstanding office records before closing this case.']);

        $this->assertSame($caseBefore, $this->case->fresh()->getAttributes());
        $this->assertSame($recordStatus, $record->fresh()->status);
        $this->assertSame($eventsBefore, CaseEvent::count());
        $this->assertSame($noticesBefore, SystemNotification::count());
    }

    public static function unfinishedClosures(): array
    {
        return [
            'draft prevents closure' => ['draft', 'closed'],
            'draft prevents resolution' => ['draft', 'resolved'],
            'draft prevents rejection' => ['draft', 'rejected'],
            'follow-up prevents closure' => ['published', 'closed'],
            'follow-up prevents resolution' => ['published', 'resolved'],
            'follow-up prevents rejection' => ['published', 'rejected'],
        ];
    }

    #[DataProvider('finishedOfficeWork')]
    public function test_finishing_office_work_allows_explicit_case_closure(string $initialStatus, string $action): void
    {
        $this->giveCaseToGuidance();
        $record = $this->guidanceRecord($initialStatus);
        $this->actingAs($this->guidance);
        if ($action === 'complete') {
            $this->post(route('workflow.office-records.complete', $record), [
                'record_revision' => $record->revision, 'private_result' => 'PrivateOfficeCompletionMarker: the follow-up was recorded.',
            ])->assertSessionHasNoErrors();
        } else {
            $this->post(route('workflow.office-records.cancel', $record), [
                'record_revision' => $record->revision, 'private_reason' => 'PrivateOfficeCancellationMarker: this entry is superseded.',
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame('open', $this->case->fresh()->case_status);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->patch(route('workflow.cases.update', $this->case), [
            'case_status' => 'closed', 'resolution_summary' => 'Case closure was reviewed separately.', 'appointment_revision' => 0, 'current_appointment_id' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->case->fresh()->case_status);
        $this->assertNotNull($this->case->fresh()->closed_at);
        $this->assertSame($action === 'complete' ? 'completed' : 'cancelled', $record->fresh()->status);
    }

    public static function finishedOfficeWork(): array
    {
        return [
            'cancel draft' => ['draft', 'cancel'],
            'cancel published aftercare' => ['published', 'cancel'],
            'complete published aftercare' => ['published', 'complete'],
        ];
    }

    public function test_a_published_dean_decision_does_not_require_a_follow_up_to_close_the_case(): void
    {
        $record = $this->office->createDraft($this->case, $this->dean, $this->deanPayload());
        $this->actingAs($this->faculty)->patch(route('workflow.cases.update', $this->case), [
            'case_status' => 'closed', 'resolution_summary' => 'Academic review is complete.', 'appointment_revision' => 0, 'current_appointment_id' => 0,
        ])->assertSessionHasErrors('case_status');
        $this->office->publish($record, $this->dean, $record->revision);
        $this->assertSame('completed', $record->fresh()->status);
        $this->assertSame('open', $this->case->fresh()->case_status);
        $this->patch(route('workflow.cases.update', $this->case), [
            'case_status' => 'closed', 'resolution_summary' => 'Academic review is complete.', 'appointment_revision' => 0, 'current_appointment_id' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->case->fresh()->case_status);
    }

    #[DataProvider('unfinishedStatuses')]
    public function test_student_cancellation_keeps_the_case_open_for_outstanding_office_work(string $status): void
    {
        $this->giveCaseToGuidance();
        $record = $this->guidanceRecord($status);
        $appointment = $this->appointment($this->guidance);
        $this->actingAs($this->student)->post(route('student.appointments.cancel', $appointment), [
            'appointment_revision' => 1, 'reason' => 'The meeting is no longer needed.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->assertSame('in_progress', $this->case->fresh()->case_status);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertSame($status, $record->fresh()->status);
        $this->assertNull($record->fresh()->private_result);
    }

    public static function unfinishedStatuses(): array { return [['draft'], ['published']]; }

    public function test_completed_office_history_does_not_keep_a_cancelled_appointment_case_open(): void
    {
        $this->giveCaseToGuidance();
        $record = $this->guidanceRecord('published');
        $this->office->completeFollowUp($record, $this->guidance, 'The follow-up result was verified.', $record->revision);
        $appointment = $this->appointment($this->guidance);
        $this->actingAs($this->student)->post(route('student.appointments.cancel', $appointment), [
            'appointment_revision' => 1, 'reason' => 'The meeting is no longer needed.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->case->fresh()->case_status);
        $this->assertNotNull($this->case->fresh()->closed_at);
        $this->assertSame('completed', $record->fresh()->status);
    }

    #[DataProvider('unfinishedReferralTransitions')]
    public function test_bound_office_work_blocks_its_referral_terminal_transition(string $status, string $transition): void
    {
        $referral = $this->referral($this->guidance);
        $record = $this->guidanceRecord($status, $referral);
        $before = $referral->fresh()->getAttributes();
        $eventsBefore = CaseEvent::count();
        $noticesBefore = SystemNotification::count();
        $this->actingAs($this->guidance)->patch(route('workflow.referrals.update', $referral), ['status' => $transition])
            ->assertSessionHasErrors(['status' => 'Complete or cancel outstanding office records before finishing this referral.']);
        $this->assertSame($before, $referral->fresh()->getAttributes());
        $this->assertSame($status, $record->fresh()->status);
        $this->assertSame($eventsBefore, CaseEvent::count());
        $this->assertSame($noticesBefore, SystemNotification::count());
    }

    public static function unfinishedReferralTransitions(): array
    {
        return [['draft', 'resolved'], ['draft', 'declined'], ['published', 'resolved'], ['published', 'declined']];
    }

    public function test_pending_aftercare_still_allows_referral_progress_and_preserves_referral_state_after_meeting_cancellation(): void
    {
        $referral = $this->referral($this->guidance);
        $record = $this->guidanceRecord('published', $referral);
        $this->actingAs($this->guidance)->patch(route('workflow.referrals.update', $referral), ['status' => 'in_progress'])
            ->assertSessionHasNoErrors();
        $appointment = $this->appointment($this->faculty);
        $this->actingAs($this->student)->post(route('student.appointments.cancel', $appointment), [
            'appointment_revision' => 1, 'reason' => 'The meeting is no longer needed.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $referral->fresh()->status);
        $this->assertSame('referred', $this->case->fresh()->case_status);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertSame('published', $record->fresh()->status);
    }

    #[DataProvider('finishedOfficeWork')]
    public function test_finishing_bound_work_allows_its_recipient_to_resolve_the_referral(string $initialStatus, string $action): void
    {
        $referral = $this->referral($this->guidance);
        $record = $this->guidanceRecord($initialStatus, $referral);
        if ($action === 'complete') {
            $this->office->completeFollowUp($record, $this->guidance, 'The follow-up result was verified.', $record->revision);
        } else {
            $this->office->cancel($record, $this->guidance, 'This office entry is superseded.', $record->revision);
        }
        $this->assertSame('accepted', $referral->fresh()->status);
        $this->actingAs($this->guidance)->patch(route('workflow.referrals.update', $referral), ['status' => 'resolved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('resolved', $referral->fresh()->status);
        $this->assertNotNull($referral->fresh()->resolved_at);
        $this->assertNull($this->case->fresh()->closed_at);
        $this->actingAs($this->faculty)->patch(route('workflow.cases.update', $this->case), [
            'case_status' => 'closed', 'resolution_summary' => 'Referred work is complete.', 'appointment_revision' => 0, 'current_appointment_id' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->case->fresh()->case_status);
    }

    public function test_a_different_referral_can_finish_while_guidance_aftercare_is_pending(): void
    {
        $guidanceReferral = $this->referral($this->guidance);
        $deanReferral = $this->referral($this->dean);
        $record = $this->guidanceRecord('published', $guidanceReferral);
        $this->actingAs($this->dean)->patch(route('workflow.referrals.update', $deanReferral), ['status' => 'resolved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('resolved', $deanReferral->fresh()->status);
        $this->assertSame('accepted', $guidanceReferral->fresh()->status);
        $this->assertSame('published', $record->fresh()->status);
    }

    public function test_case_pages_show_only_each_audiences_explicit_summary_and_their_own_office_private_record(): void
    {
        $this->case->request->update(['concern_title' => 'OriginatingCasePrivateTitleMarker', 'concern_description' => 'OriginatingCasePrivateDescriptionMarker']);
        $referral = $this->referral($this->guidance);
        $deanRecord = $this->office->createDraft($this->case, $this->dean, $this->deanPayload());
        $guidanceRecord = $this->guidanceRecord('draft', $referral);

        foreach (['student' => $this->student, 'faculty' => $this->faculty] as $prefix => $viewer) {
            $this->actingAs($viewer)->get(route($prefix.'.cases.show', $this->case))->assertOk()
                ->assertDontSee('PrivateDeanTitleMarker')->assertDontSee('PrivateDeanReasonMarker')
                ->assertDontSee('PrivateGuidanceTitleMarker')->assertDontSee('PrivateGuidanceDetailsMarker')
                ->assertDontSee('DeanStudentSummaryMarker')->assertDontSee('GuidanceStudentSummaryMarker')
                ->assertDontSee('DeanStaffSummaryMarker')->assertDontSee('GuidanceStaffSummaryMarker');
        }
        $this->office->publish($deanRecord, $this->dean, $deanRecord->revision);
        $this->office->publish($guidanceRecord, $this->guidance, $guidanceRecord->revision);
        $guidanceRecord->refresh();
        $this->office->completeFollowUp($guidanceRecord, $this->guidance, 'PrivateGuidanceResultMarker', $guidanceRecord->revision);

        $studentPage = $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertSee('DeanStudentSummaryMarker')->assertSee('GuidanceStudentSummaryMarker')
            ->assertDontSee('DeanStaffSummaryMarker')->assertDontSee('GuidanceStaffSummaryMarker');
        $facultyPage = $this->actingAs($this->faculty)->get(route('faculty.cases.show', $this->case))->assertOk()
            ->assertSee('DeanStaffSummaryMarker')->assertSee('GuidanceStaffSummaryMarker')
            ->assertDontSee('DeanStudentSummaryMarker')->assertDontSee('GuidanceStudentSummaryMarker');
        foreach ([$studentPage, $facultyPage] as $page) {
            $page->assertDontSee('PrivateDeanTitleMarker')->assertDontSee('PrivateDeanReasonMarker')
                ->assertDontSee('PrivateGuidanceTitleMarker')->assertDontSee('PrivateGuidanceDetailsMarker')
                ->assertDontSee('PrivateGuidanceResultMarker');
        }
        $this->actingAs($this->guidance)->get(route('guidance.cases.show', $this->case))->assertOk()
            ->assertSee('PrivateGuidanceTitleMarker')->assertSee('PrivateGuidanceDetailsMarker')->assertSee('PrivateGuidanceResultMarker')
            ->assertDontSee('PrivateDeanTitleMarker')->assertDontSee('PrivateDeanReasonMarker')->assertDontSee('DeanStaffSummaryMarker')
            ->assertDontSee('DeanStudentSummaryMarker')->assertDontSee('OriginatingCasePrivateTitleMarker')->assertDontSee('OriginatingCasePrivateDescriptionMarker');
    }

    public function test_another_named_recipient_cannot_read_the_first_recipients_private_record_or_shared_feedback(): void
    {
        $other = User::create(['institutional_id' => 'OFFICE-INTEGRATION-STAFF', 'name' => 'Fictional Office Recipient',
            'email' => 'office-recipient@example.test', 'password' => 'test-password123', 'role' => User::ROLE_GUIDANCE_SAO,
            'account_status' => 'active', 'department_name' => 'Student Services']);
        $firstReferral = $this->referral($this->guidance);
        $this->referral($other);
        $this->guidanceRecord('published', $firstReferral);
        $this->actingAs($other)->get(route('guidance.cases.show', $this->case))->assertOk()
            ->assertDontSee('PrivateGuidanceTitleMarker')->assertDontSee('PrivateGuidanceDetailsMarker')
            ->assertDontSee('GuidanceStudentSummaryMarker')->assertDontSee('GuidanceStaffSummaryMarker');
    }

    public function test_cancelling_a_published_record_preserves_shared_history_without_exposing_its_private_reason(): void
    {
        $referral = $this->referral($this->guidance);
        $record = $this->guidanceRecord('published', $referral);
        $this->office->cancel($record, $this->guidance, 'PrivateOfficeCancellationMarker: superseded after review.', $record->revision);
        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertSee('GuidanceStudentSummaryMarker')->assertDontSee('GuidanceStaffSummaryMarker')->assertDontSee('PrivateOfficeCancellationMarker');
        $this->actingAs($this->faculty)->get(route('faculty.cases.show', $this->case))->assertOk()
            ->assertSee('GuidanceStaffSummaryMarker')->assertDontSee('GuidanceStudentSummaryMarker')->assertDontSee('PrivateOfficeCancellationMarker');
        $this->assertSame('cancelled', $record->fresh()->status);
        $this->assertNotNull($record->fresh()->published_at);
    }

    private function giveCaseToGuidance(): void
    {
        $this->case->update(['assigned_user_id' => $this->guidance->id, 'assigned_role' => $this->guidance->role]);
        $this->case->request->update(['assigned_faculty_id' => null,
            'concern_category_id' => ConcernCategory::where('category_code', 'student_welfare')->value('id')]);
        $this->case->refresh();
    }

    private function guidanceRecord(string $status = 'draft', ?Referral $referral = null): OfficeCaseRecord
    {
        $record = $this->office->createDraft($this->case, $this->guidance, [
            'record_type' => 'guidance_intervention', 'referral_id' => $referral?->id, 'title' => 'PrivateGuidanceTitleMarker',
            'outcome' => 'follow_up_planned', 'recorded_on' => '2026-09-20', 'follow_up_on' => '2026-09-21',
            'private_details' => 'PrivateGuidanceDetailsMarker', 'student_summary' => 'GuidanceStudentSummaryMarker', 'staff_summary' => 'GuidanceStaffSummaryMarker',
        ]);
        if ($status === 'published') {
            $this->office->publish($record, $this->guidance, $record->revision);
        }
        return $record->fresh();
    }

    private function deanPayload(): array
    {
        return ['record_type' => 'dean_decision', 'title' => 'PrivateDeanTitleMarker', 'outcome' => 'approved',
            'recorded_on' => '2026-09-20', 'private_details' => 'PrivateDeanReasonMarker',
            'student_summary' => 'DeanStudentSummaryMarker', 'staff_summary' => 'DeanStaffSummaryMarker'];
    }

    private function referral(User $recipient): Referral
    {
        return Referral::create(['referral_number' => 'RF-OFFICE-INTEGRATION-'.(++$this->sequence),
            'consultation_case_id' => $this->case->id, 'referred_by' => $this->faculty->id,
            'target_role' => $recipient->role, 'target_user_id' => $recipient->id, 'reason' => 'Office review requested.',
            'minimum_necessary_summary' => 'A fictional student requests office assistance.',
            'status' => 'accepted', 'referred_at' => now(), 'accepted_at' => now()]);
    }

    private function appointment(User $provider): AppointmentSchedule
    {
        $this->case->update(['case_status' => 'appointment_confirmed']);
        $this->case->request->update(['request_status' => 'appointment_confirmed']);
        $appointment = AppointmentSchedule::create(['consultation_case_id' => $this->case->id, 'meeting_number' => 1, 'student_id' => $this->student->id,
            'provider_user_id' => $provider->id, 'proposed_by' => $provider->id, 'scheduled_start' => now()->addHours(2),
            'scheduled_end' => now()->addHours(3), 'mode' => 'Online', 'status' => 'confirmed', 'student_confirmed_at' => now()]);
        $this->case->update(['current_appointment_id' => $appointment->id]);
        return $appointment;
    }
}
