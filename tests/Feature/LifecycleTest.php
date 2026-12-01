<?php

namespace Tests\Feature;

use App\Models\AppointmentSchedule;
use App\Models\CaseNote;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\Referral;
use App\Models\User;
use App\Services\SmartSchedulingService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private User $dean;
    private User $guidance;
    private User $admin;
    private ConsultationCase $case;
    private ConsultationRequest $consultation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student', 'faculty', 'dean', 'guidance', 'admin'] as $role) {
            $this->{$role} = User::where('email', $role.'@consulta.ai')->firstOrFail();
        }
        $this->case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
        $this->consultation = $this->case->request;
    }

    public function test_student_confirmation_updates_all_records_and_records_an_event(): void
    {
        $appointment = $this->appointment();
        $this->actingAs($this->student)->postJson(route('student.appointments.confirm', $appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertRedirect();
        $this->assertStates($appointment, 'confirmed', 'appointment_confirmed', 'appointment_confirmed');
        $this->assertNotNull($appointment->fresh()->student_confirmed_at);
        $this->assertDatabaseHas('case_events', ['consultation_case_id' => $this->case->id, 'appointment_id' => $appointment->id, 'actor_user_id' => $this->student->id]);
        $count = DB::table('case_events')->count();
        $this->postJson(route('student.appointments.confirm', $appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertUnprocessable();
        $this->assertSame($count, DB::table('case_events')->count());
    }

    public function test_reschedule_and_decline_keep_the_original_slot_and_consistent_states(): void
    {
        $appointment = $this->appointment('confirmed');
        $original = $appointment->scheduled_start->toDateTimeString();
        $this->actingAs($this->student)->postJson(route('student.appointments.reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision] + $this->reschedulePayload())->assertRedirect();
        $this->assertStates($appointment, 'reschedule_requested', 'reschedule_requested', 'reschedule_requested');
        $this->assertNull($appointment->fresh()->student_confirmed_at);
        $this->actingAs($this->faculty)->postJson(route('faculty.appointments.reject-reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason' => 'The original date remains available.'])->assertRedirect();
        $this->assertStates($appointment, 'pending_student_confirmation', 'schedule_proposed', 'scheduled');
        $this->assertSame($original, $appointment->fresh()->scheduled_start->toDateTimeString());
        $this->assertSame('The original date remains available.', $appointment->fresh()->reschedule_decision_note);
        $this->actingAs($this->student)->postJson(route('student.appointments.confirm', $appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertRedirect();
        $this->assertStates($appointment, 'confirmed', 'appointment_confirmed', 'appointment_confirmed');
    }

    public function test_replacement_proposal_preserves_schedule_history_and_clears_old_response_fields(): void
    {
        $appointment = $this->appointment('confirmed');
        $oldStart = $appointment->local_scheduled_start->format('Y-m-d');
        $this->actingAs($this->student)->postJson(route('student.appointments.reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision] + $this->reschedulePayload())->assertRedirect();
        // Historical timestamps must never leak into a replacement proposal, even in a repaired old record.
        $appointment->update(['cancelled_at' => now()->subDays(2), 'completed_at' => now()->subDays(3), 'cancellation_reason' => 'Prior obsolete cancellation.']);
        $candidate = app(SmartSchedulingService::class)->recommendSlots($this->consultation->fresh(), 250)->first();
        $this->assertNotNull($candidate);
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.propose', $this->consultation), ['current_appointment_id' => $this->consultation->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $this->consultation->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key' => $candidate->key, 'faculty_note' => 'The alternative date is available.'])->assertRedirect();
        $this->assertStates($appointment, 'pending_student_confirmation', 'schedule_proposed', 'scheduled');
        $appointment->refresh();
        $this->assertSame(\App\Support\SchoolTime::utc($candidate->start)->toDateTimeString(), $appointment->scheduled_start->toDateTimeString());
        foreach (['requested_date', 'requested_time', 'cancelled_at', 'completed_at', 'student_confirmed_at', 'cancellation_reason'] as $field) {
            $this->assertNull($appointment->{$field}, $field.' must be cleared for the replacement proposal.');
        }
        $history = DB::table('case_events')->where('consultation_case_id', $this->case->id)->get()->map(fn ($row) => json_decode($row->metadata ?? '{}', true))->first(fn ($data) => isset($data['previous_schedule'], $data['new_schedule']));
        $this->assertNotNull($history, 'Replacement must retain old and new schedule snapshots.');
        $this->assertStringContainsString($oldStart, json_encode($history['previous_schedule']));
        $this->assertStringContainsString($candidate->start->format('Y-m-d'), json_encode($history['new_schedule']));
        $this->assertSame(1, AppointmentSchedule::where('consultation_case_id', $this->case->id)->count());
    }

    #[DataProvider('activeAppointmentStates')]
    public function test_student_cancellation_closes_records_preserves_reason_and_releases_the_slot(string $state): void
    {
        $appointment = $this->appointment($state);
        $reason = 'I cannot attend this consultation date.';
        $this->actingAs($this->student)->postJson(route('student.appointments.cancel', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason' => $reason])->assertRedirect();
        $this->assertStates($appointment, 'cancelled', 'cancelled', 'cancelled');
        $this->assertSame($reason, $appointment->fresh()->cancellation_reason);
        $this->assertNotNull($appointment->fresh()->cancelled_at);
        $this->assertNotNull($this->case->fresh()->closed_at);
        $this->assertDatabaseHas('case_events', ['appointment_id' => $appointment->id, 'actor_user_id' => $this->student->id, 'reason' => $reason]);
        $this->assertFalse(AppointmentSchedule::where('provider_user_id', $this->faculty->id)->whereIn('status', ['pending_student_confirmation', 'confirmed', 'reschedule_requested'])->where('scheduled_start', '<', $appointment->scheduled_end)->where('scheduled_end', '>', $appointment->scheduled_start)->exists());
        $count = DB::table('case_events')->count();
        $this->postJson(route('student.appointments.cancel', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason' => $reason])->assertUnprocessable();
        $this->postJson(route('student.appointments.confirm', $appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertUnprocessable();
        $this->postJson(route('student.appointments.reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision] + $this->reschedulePayload())->assertUnprocessable();
        $this->assertSame($count, DB::table('case_events')->count());
    }

    public static function activeAppointmentStates(): array
    {
        return [['pending_student_confirmation'], ['confirmed'], ['reschedule_requested']];
    }

    public function test_other_students_cannot_confirm_reschedule_or_cancel_an_appointment(): void
    {
        $appointment = $this->appointment();
        $other = User::where('email', 'student2@consulta.ai')->firstOrFail();
        $this->actingAs($other)->postJson(route('student.appointments.confirm', $appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertForbidden();
        $this->postJson(route('student.appointments.reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision] + $this->reschedulePayload())->assertForbidden();
        $this->postJson(route('student.appointments.cancel', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason' => 'Another student attempts cancellation.'])->assertForbidden();
        $this->assertStates($appointment, 'pending_student_confirmation', 'schedule_proposed', 'scheduled');
    }

    public function test_an_expired_proposal_cannot_be_confirmed(): void
    {
        $appointment = $this->appointment('pending_student_confirmation', true);
        $this->actingAs($this->student)->postJson(route('student.appointments.confirm', $appointment), ['appointment_revision' => $appointment->fresh()->revision])->assertUnprocessable();
        $this->assertSame('pending_student_confirmation', $appointment->fresh()->status);
    }

    #[DataProvider('attendanceOutcomes')]
    public function test_provider_records_attendance_and_keeps_follow_up_case_open(string $outcome, string $caseStatus): void
    {
        $appointment = $this->appointment('confirmed', true);
        $this->actingAs($this->faculty)->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => $outcome, 'reason' => 'Attendance recorded after the appointment.'])->assertRedirect();
        $this->assertStates($appointment, $outcome, $outcome, $caseStatus);
        $this->assertNull($this->case->fresh()->closed_at);
        if ($outcome === 'completed') {
            $this->assertNotNull($appointment->fresh()->completed_at);
        } else {
            $this->assertNull($appointment->fresh()->completed_at);
        }
        $this->assertDatabaseHas('case_events', ['appointment_id' => $appointment->id, 'actor_user_id' => $this->faculty->id, 'reason' => 'Attendance recorded after the appointment.']);
        $this->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => $outcome, 'reason' => 'Duplicate attendance submission.'])->assertUnprocessable();
    }

    public static function attendanceOutcomes(): array
    {
        return [['completed', 'in_progress'], ['no_show', 'awaiting_student']];
    }

    public function test_attendance_requires_ended_confirmed_appointment_and_valid_reason(): void
    {
        $appointment = $this->appointment('confirmed');
        $this->actingAs($this->faculty)->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'The date has not arrived yet.'])->assertUnprocessable();
        $appointment->update(['scheduled_start' => now()->subHours(2), 'scheduled_end' => now()->subHour(), 'status' => 'pending_student_confirmation']);
        $this->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'This proposal was never confirmed.'])->assertUnprocessable();
        $appointment->update(['status' => 'confirmed']);
        $this->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => ''])->assertRedirect()->assertSessionHasErrors('reason');
        $this->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'unknown', 'reason' => 'Invalid attendance choice.'])->assertRedirect()->assertSessionHasErrors('outcome');
        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_attendance_requires_exact_provider_and_case_permission(): void
    {
        $appointment = $this->appointment('confirmed', true);
        $otherFaculty = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        foreach ([$this->student, $otherFaculty, $this->dean, $this->guidance, $this->admin] as $user) {
            $this->actingAs($user)->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'This account is not the provider.'])->assertForbidden();
        }
        // An old provider ID cannot defeat the welfare confidentiality rule.
        $this->consultation->update(['concern_category_id' => ConcernCategory::where('category_code', 'student_welfare')->firstOrFail()->id]);
        $this->actingAs($this->faculty)->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'An outdated provider assignment.'])->assertForbidden();
        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_terminal_case_blocks_student_and_provider_appointment_actions(): void
    {
        $appointment = $this->appointment('confirmed', true);
        $this->case->update(['case_status' => 'closed', 'closed_at' => now()]);
        $this->consultation->update(['request_status' => 'completed']);
        $this->actingAs($this->faculty)->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'A stale completed case page.'])->assertUnprocessable();
        $this->actingAs($this->student)->postJson(route('student.appointments.reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision] + $this->reschedulePayload())->assertUnprocessable();
        $this->postJson(route('student.appointments.cancel', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason' => 'A stale appointment cancellation.'])->assertUnprocessable();
        $this->assertSame('closed', $this->case->fresh()->case_status);
    }

    #[DataProvider('closureStates')]
    public function test_closure_requires_a_reason_and_cancels_a_future_booking(string $status): void
    {
        $appointment = $this->appointment('confirmed');
        $this->actingAs($this->faculty)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => $status, 'resolution_summary' => ''])->assertRedirect()->assertSessionHasErrors('resolution_summary');
        $reason = 'The case decision has been documented.';
        $this->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => $status, 'resolution_summary' => $reason])->assertRedirect();
        $this->assertStates($appointment, 'cancelled', $status === 'rejected' ? 'rejected' : 'completed', $status);
        $this->assertNotNull($this->case->fresh()->closed_at);
        $this->assertNotNull($appointment->fresh()->cancelled_at);
        $this->assertSame($reason, $this->case->fresh()->resolution_summary);
        $this->assertDatabaseHas('case_events', ['consultation_case_id' => $this->case->id, 'actor_user_id' => $this->faculty->id, 'reason' => $reason]);
    }

    public static function closureStates(): array
    {
        return [['resolved'], ['closed'], ['rejected']];
    }

    public function test_manual_case_status_does_not_override_active_appointment(): void
    {
        $appointment = $this->appointment('confirmed');
        $this->actingAs($this->faculty)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'in_progress', 'resolution_summary' => 'A conflicting manual status change.'])->assertRedirect()->assertSessionHasErrors('case_status');
        $this->assertStates($appointment, 'confirmed', 'appointment_confirmed', 'appointment_confirmed');
    }

    public function test_past_confirmed_attendance_must_be_recorded_before_closure(): void
    {
        $appointment = $this->appointment('confirmed', true);
        $this->actingAs($this->faculty)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'Trying closure before attendance.'])->assertRedirect()->assertSessionHasErrors('case_status');
        $this->assertStates($appointment, 'confirmed', 'appointment_confirmed', 'appointment_confirmed');
        $this->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'Both participants attended today.'])->assertRedirect();
        $this->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'Consultation and follow-up finished.'])->assertRedirect();
        $this->assertStates($appointment, 'completed', 'completed', 'closed');
    }

    public function test_past_unconfirmed_proposal_can_be_cancelled_during_closure(): void
    {
        $appointment = $this->appointment('pending_student_confirmation', true);
        $this->actingAs($this->faculty)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'The unconfirmed proposal has expired.'])->assertRedirect();
        $this->assertStates($appointment, 'cancelled', 'completed', 'closed');
    }

    public function test_unresolved_referral_blocks_case_closure(): void
    {
        $referral = $this->referral();
        foreach (['pending', 'accepted', 'in_progress'] as $status) {
            $referral->update(['status' => $status]);
            $this->actingAs($this->faculty)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'This referral still needs a decision.'])->assertRedirect()->assertSessionHasErrors('case_status');
        }
        $referral->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'The referral has now been resolved.'])->assertRedirect();
        $this->assertSame('closed', $this->case->fresh()->case_status);
    }

    public function test_reopening_requires_reason_preserves_terminal_appointment_and_prevents_rescheduling(): void
    {
        $appointment = $this->appointment('confirmed', true);
        $this->actingAs($this->faculty)->postJson(route('workflow.appointments.attendance', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'outcome' => 'completed', 'reason' => 'Consultation attendance recorded.'])->assertRedirect();
        $this->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'The earlier concern was resolved.'])->assertRedirect();
        $oldCompletion = $appointment->fresh()->completed_at->toDateTimeString();
        $eventsBefore = DB::table('case_events')->where('consultation_case_id', $this->case->id)->pluck('id')->all();
        $this->postJson(route('workflow.cases.reopen', $this->case), ['current_appointment_id' => $appointment->id, 'appointment_revision' => $appointment->fresh()->revision, 'reason' => ''])->assertRedirect()->assertSessionHasErrors('reason');
        $this->postJson(route('workflow.cases.reopen', $this->case), ['current_appointment_id' => $appointment->id, 'appointment_revision' => $appointment->fresh()->revision, 'reason' => 'A follow-up on the original concern.'])->assertRedirect();
        $this->assertStates($appointment, 'completed', 'follow_up', 'in_progress');
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertSame($oldCompletion, $appointment->fresh()->completed_at->toDateTimeString());
        foreach ($eventsBefore as $id) {
            $this->assertDatabaseHas('case_events', ['id' => $id]);
        }
        $this->postJson(route('workflow.cases.reopen', $this->case), ['current_appointment_id' => $appointment->id, 'appointment_revision' => $appointment->fresh()->revision, 'reason' => 'The case is already open.'])->assertUnprocessable();
        $this->actingAs($this->student)->postJson(route('student.appointments.reschedule', $appointment), ['appointment_revision' => $appointment->fresh()->revision] + $this->reschedulePayload())->assertUnprocessable();
        // Also defend against old requests whose status was repaired independently.
        $this->consultation->update(['request_status' => 'faculty_review']);
        $candidate = app(SmartSchedulingService::class)->recommendSlots($this->consultation->fresh(), 250)->first();
        $this->assertNotNull($candidate);
        $this->actingAs($this->faculty)->postJson(route('faculty.requests.propose', $this->consultation), ['current_appointment_id' => $this->consultation->fresh()->consultationCase?->current_appointment_id ?? 0, 'appointment_revision' => $this->consultation->fresh()->appointmentSchedule?->revision ?? 0, 'candidate_key' => $candidate->key])->assertUnprocessable();
        $this->assertSame('completed', $appointment->fresh()->status);
    }

    public function test_student_admin_unrelated_and_referral_only_accounts_cannot_close_or_reopen(): void
    {
        $this->referral();
        $otherFaculty = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        foreach ([$this->student, $this->admin, $otherFaculty, $this->guidance] as $user) {
            $this->actingAs($user)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'An unauthorized case closure.'])->assertForbidden();
            $this->postJson(route('workflow.cases.reopen', $this->case), ['current_appointment_id' => 0, 'appointment_revision' => 0, 'reason' => 'An unauthorized case reopening.'])->assertForbidden();
        }
        $this->assertSame('open', $this->case->fresh()->case_status);
    }

    public function test_terminal_case_cannot_be_revived_by_creating_a_referral_or_generic_status_update(): void
    {
        $this->actingAs($this->faculty)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed', 'resolution_summary' => 'The consultation has been closed.'])->assertRedirect();
        $this->postJson(route('workflow.cases.referrals.store', $this->case), ['target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $this->guidance->id, 'reason' => 'A stale referral form submission.', 'minimum_necessary_summary' => 'Only a minimum necessary summary.'])->assertUnprocessable();
        $this->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'open', 'resolution_summary' => 'Trying to avoid explicit reopening.'])->assertUnprocessable();
        $this->assertSame('closed', $this->case->fresh()->case_status);
        $this->assertSame(0, Referral::where('consultation_case_id', $this->case->id)->count());
    }

    public function test_event_and_note_visibility_does_not_expand_referral_access(): void
    {
        $this->referral();
        $this->insertEvent('PrivateLifecycleLabel', 'PrivateLifecycleReason', 'case_team');
        $this->insertEvent('StudentLifecycleLabel', 'StudentLifecycleReason', 'student_visible');
        CaseNote::create(['consultation_case_id' => $this->case->id, 'author_user_id' => $this->faculty->id, 'note_type' => 'general', 'visibility_scope' => 'case_team', 'title' => 'Internal note', 'content' => 'PrivateLifecycleNoteContent']);
        $this->actingAs($this->faculty)->get(route('faculty.cases.show', $this->case))->assertOk()->assertSee('PrivateLifecycleReason');
        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()->assertSee('StudentLifecycleLabel')->assertDontSee('PrivateLifecycleReason')->assertDontSee('PrivateLifecycleNoteContent');
        $this->actingAs($this->guidance)->get(route('guidance.cases.show', $this->case))->assertOk()->assertSee('Referral context')->assertDontSee('PrivateLifecycleLabel')->assertDontSee('StudentLifecycleLabel')->assertDontSee('PrivateLifecycleReason')->assertDontSee('PrivateLifecycleNoteContent');
    }

    private function appointment(string $status = 'pending_student_confirmation', bool $past = false): AppointmentSchedule
    {
        $start = $past ? now()->subHours(2)->startOfMinute() : now()->addDays(3)->setTime(14, 0);
        $caseStatus = match ($status) {
            'confirmed' => 'appointment_confirmed',
            'reschedule_requested' => 'reschedule_requested',
            default => 'scheduled',
        };
        $requestStatus = $status === 'pending_student_confirmation' ? 'schedule_proposed' : $caseStatus;
        $this->consultation->update(['request_status' => $requestStatus, 'reviewed_at' => now(), 'reviewed_by' => $this->faculty->id]);
        $this->case->update(['case_status' => $caseStatus, 'closed_at' => null]);

        $appointment = AppointmentSchedule::create([
            'consultation_case_id' => $this->case->id, 'meeting_number' => 1, 'student_id' => $this->student->id,
            'provider_user_id' => $this->faculty->id, 'proposed_by' => $this->faculty->id,
            'scheduled_start' => $start, 'scheduled_end' => $start->copy()->addMinutes(30),
            'mode' => 'Face-to-face', 'location_or_link' => 'Sample consultation room', 'status' => $status,
            'student_confirmed_at' => $status === 'confirmed' ? now()->subDays(4) : null,
            'requested_date' => $status === 'reschedule_requested' ? today()->addDays(7) : null,
            'reschedule_reason' => $status === 'reschedule_requested' ? 'An academic activity conflicts with the date.' : null,
        ]);
        $this->case->update(['current_appointment_id' => $appointment->id]);
        return $appointment;
    }

    public function test_cancellation_preserves_active_referral_work_and_does_not_hide_the_recipient_case(): void
    {
        $appointment = $this->appointment('confirmed');
        $referral = $this->referral();
        $this->actingAs($this->student)->post(route('student.appointments.cancel', $appointment), ['appointment_revision' => $appointment->fresh()->revision, 'reason' => 'The proposed meeting is no longer needed.'])->assertSessionHasNoErrors();
        $this->assertStates($appointment, 'cancelled', 'cancelled', 'referred');
        $this->assertNull($this->case->fresh()->closed_at);
        $this->assertSame('pending', $referral->fresh()->status);
        $this->actingAs($this->guidance)->get(route('guidance.cases.show', $this->case))->assertOk()->assertSee($referral->minimum_necessary_summary);
        $this->patch(route('workflow.referrals.update', $referral), ['status' => 'declined'])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $this->case->fresh()->case_status);
    }

    public function test_failed_event_write_rolls_back_the_entire_cancellation(): void
    {
        $appointment = $this->appointment('confirmed');
        DB::statement("CREATE TRIGGER fail_case_event BEFORE INSERT ON case_events BEGIN SELECT RAISE(ABORT, 'fixture event failure'); END");
        try {
            app(\App\Services\CaseLifecycleService::class)->cancel($appointment, $this->student, 'A cancellation used to check rollback.', $appointment->fresh()->revision);
            $this->fail('Event write must fail for this isolated fixture.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertStringContainsString('fixture event failure', $exception->getMessage());
        }
        $this->assertStates($appointment, 'confirmed', 'appointment_confirmed', 'appointment_confirmed');
        $this->assertNull($appointment->fresh()->cancelled_at);
        $this->assertSame(0, DB::table('case_events')->count());
    }

    public function test_stale_bound_appointment_cannot_confirm_after_cancellation(): void
    {
        $appointment = $this->appointment();
        $scheduler = app(SmartSchedulingService::class);
        $stale = $appointment->fresh();
        app(\App\Services\CaseLifecycleService::class)->cancel($appointment, $this->student, 'The planned consultation is cancelled.', $appointment->fresh()->revision);
        try {
            $scheduler->confirm($stale, $this->student, $appointment->fresh()->revision);
            $this->fail('A stale model must not revive a cancelled appointment.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
        $this->assertStates($appointment, 'cancelled', 'cancelled', 'cancelled');
    }

    private function assertStates(AppointmentSchedule $appointment, string $appointmentStatus, string $requestStatus, string $caseStatus): void
    {
        $this->assertSame($appointmentStatus, $appointment->fresh()->status, 'Appointment status');
        $this->assertSame($requestStatus, $this->consultation->fresh()->request_status, 'Request status');
        $this->assertSame($caseStatus, $this->case->fresh()->case_status, 'Case status');
    }

    private function reschedulePayload(): array
    {
        return ['requested_date' => today()->addDays(9)->toDateString(), 'requested_time' => '14:00', 'reason' => 'A required academic activity conflicts with this date.'];
    }

    private function referral(): Referral
    {
        return Referral::create(['referral_number' => 'RF-LIFECYCLE-001', 'consultation_case_id' => $this->case->id, 'referred_by' => $this->faculty->id, 'target_role' => User::ROLE_GUIDANCE_SAO, 'target_user_id' => $this->guidance->id, 'reason' => 'A minimum necessary referral reason.', 'minimum_necessary_summary' => 'A fictional shared referral summary.', 'status' => 'pending', 'referred_at' => now()]);
    }

    private function insertEvent(string $label, string $reason, string $visibility): void
    {
        DB::table('case_events')->insert(['consultation_case_id' => $this->case->id, 'appointment_id' => null, 'actor_user_id' => $this->faculty->id, 'event_type' => 'case_status_updated', 'label' => $label, 'reason' => $reason, 'visibility_scope' => $visibility, 'metadata' => json_encode(['previous_status' => 'open']), 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }
}
