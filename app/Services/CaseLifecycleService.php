<?php

namespace App\Services;

use App\Models\AppointmentSchedule;
use App\Models\CaseEvent;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Support\CaseAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CaseLifecycleService
{
    public const TERMINAL_CASES = ['resolved', 'closed', 'rejected', 'cancelled'];
    public const ACTIVE_APPOINTMENTS = ['pending_student_confirmation', 'confirmed', 'reschedule_requested', 'rescheduled'];

    /** All lifecycle writers use participants -> request -> case -> appointment -> referral locks. */
    public function withLockedCase(ConsultationCase $case, callable $action, array $additionalParticipantIds = []): mixed
    {
        return DB::transaction(function () use ($case, $action, $additionalParticipantIds) {
            $snapshot = ConsultationCase::with(['request', 'appointment'])->findOrFail($case->id);
            $participants = User::withTrashed()->whereIn('id', array_filter(array_merge($additionalParticipantIds, [$snapshot->student_id, $snapshot->assigned_user_id,
                $snapshot->request?->assigned_faculty_id, $snapshot->appointment?->provider_user_id])))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $request = ConsultationRequest::whereKey($snapshot->consultation_request_id)->lockForUpdate()->firstOrFail();
            $locked = ConsultationCase::whereKey($case->id)->lockForUpdate()->firstOrFail();
            $meetings = AppointmentSchedule::where('consultation_case_id', $locked->id)->orderBy('id')->lockForUpdate()->get();
            $appointment = $locked->current_appointment_id ? $meetings->firstWhere('id', $locked->current_appointment_id) : null;
            if (($meetings->isNotEmpty() && !$locked->current_appointment_id) || ($locked->current_appointment_id && !$appointment)
                || $meetings->contains(fn ($meeting) => $meeting->id !== $appointment?->id && in_array($meeting->status, self::ACTIVE_APPOINTMENTS, true))) {
                throw ValidationException::withMessages(['current_appointment_id' => 'The appointment history needs review before this action can continue.']);
            }
            $locked->setRelation('request', $request);
            $locked->setRelation('appointment', $appointment);
            $locked->setRelation('currentAppointment', $appointment);
            $locked->setRelation('appointments', $meetings);
            $request->setRelation('consultationCase', $locked);
            $request->setRelation('appointmentSchedule', $appointment);
            return $action($request, $locked, $appointment, $participants);
        }, 5);
    }

    public function assertOpen(ConsultationCase $case): void
    {
        abort_if(in_array($case->case_status, self::TERMINAL_CASES, true), 422, 'This case is closed.');
    }

    /** Compare only against the appointment reloaded under the case's write locks. */
    public function assertAppointmentRevision(?AppointmentSchedule $appointment, int $expectedRevision): void
    {
        if (($appointment?->revision ?? 0) !== $expectedRevision) {
            throw ValidationException::withMessages(['appointment_revision' => 'This appointment has changed. Refresh the page and try again.']);
        }
    }

    public function assertAppointmentHead(?AppointmentSchedule $appointment, int $expectedHeadId, int $expectedRevision): void
    {
        if (($appointment?->id ?? 0) !== $expectedHeadId || ($appointment?->revision ?? 0) !== $expectedRevision) {
            throw ValidationException::withMessages(['current_appointment_id' => 'This appointment has changed. Refresh the page and try again.']);
        }
    }

    public function snapshot(ConsultationRequest $request, ConsultationCase $case, ?AppointmentSchedule $appointment): array
    {
        return ['request_status' => $request->request_status, 'case_status' => $case->case_status,
            'category_id' => $request->concern_category_id, 'request_priority' => $request->priority, 'case_priority' => $case->priority,
            'assessment_review_status' => $request->triageLog?->review_status, 'reviewed_by' => $request->reviewed_by,
            'current_appointment_id' => $appointment?->id, 'meeting_number' => $appointment?->meeting_number,
            'appointment_revision' => $appointment?->revision,
            'closed_at' => $case->closed_at?->toIso8601String(), 'appointment_status' => $appointment?->status,
            'scheduled_start' => $appointment?->scheduled_start?->toIso8601String(),
            'scheduled_end' => $appointment?->scheduled_end?->toIso8601String(),
            'mode' => $appointment?->mode, 'location_or_link' => $appointment?->location_or_link,
            'requested_date' => $appointment?->requested_date?->toDateString(), 'requested_time' => $appointment?->requested_time,
            'student_confirmed_at' => $appointment?->student_confirmed_at?->toIso8601String(),
            'completed_at' => $appointment?->completed_at?->toIso8601String(),
            'cancelled_at' => $appointment?->cancelled_at?->toIso8601String()];
    }

    public function record(ConsultationRequest $request, ConsultationCase $case, ?AppointmentSchedule $appointment,
        User $actor, string $type, string $label, array $before, ?string $reason = null,
        string $visibility = 'case_team', array $metadata = []): CaseEvent
    {
        $event = CaseEvent::create(['consultation_case_id' => $case->id, 'appointment_id' => $appointment?->id,
            'actor_user_id' => $actor->id, 'event_type' => $type, 'label' => $label, 'reason' => $reason,
            'visibility_scope' => $visibility, 'metadata' => ['before' => $before, 'after' => $this->snapshot($request, $case, $appointment)] + $metadata,
            'occurred_at' => now()]);
        app(NotificationService::class)->caseEvent($event);
        app(AuditService::class)->log('case.'.$type, $actor, $case, ['case_event_id'=>$event->id, 'case_status'=>$case->case_status, 'appointment_status'=>$appointment?->status]);
        return $event;
    }

    public function confirm(AppointmentSchedule $appointment, User $student, int $expectedRevision): void
    {
        $this->withLockedCase($appointment->consultationCase, function ($request, $case, $current) use ($appointment, $student, $expectedRevision) {
            $this->authorizeStudent($appointment, $current, $case, $student);
            app(HitlReviewService::class)->assertComplete($request);
            $this->assertAppointmentRevision($current, $expectedRevision);
            $this->assertOpen($case);
            abort_unless($current->status === 'pending_student_confirmation' && $request->request_status === 'schedule_proposed'
                && $current->scheduled_start->isFuture(), 422, 'This appointment is not awaiting confirmation.');
            $before = $this->snapshot($request, $case, $current);
            $current->update(['revision' => $current->revision + 1, 'status' => 'confirmed', 'student_confirmed_at' => now()]);
            $request->update(['request_status' => 'appointment_confirmed']);
            $case->update(['case_status' => 'appointment_confirmed']);
            $this->record($request, $case, $current, $student, 'appointment_confirmed', 'Appointment confirmed', $before, visibility: 'student_visible');
        });
    }

    public function requestReschedule(AppointmentSchedule $appointment, User $student, array $data, int $expectedRevision): void
    {
        $this->withLockedCase($appointment->consultationCase, function ($request, $case, $current) use ($appointment, $student, $data, $expectedRevision) {
            $this->authorizeStudent($appointment, $current, $case, $student);
            app(HitlReviewService::class)->assertComplete($request);
            $this->assertAppointmentRevision($current, $expectedRevision);
            $this->assertOpen($case);
            abort_unless(in_array($current->status, ['pending_student_confirmation', 'confirmed'], true)
                && $current->scheduled_start->isFuture(), 422, 'This appointment cannot be rescheduled.');
            $before = $this->snapshot($request, $case, $current);
            $current->update(['revision' => $current->revision + 1, 'status' => 'reschedule_requested', 'reschedule_reason' => $data['reason'],
                'requested_date' => $data['requested_date'], 'requested_time' => $data['requested_time'] ?? null,
                'reschedule_decision_note' => null, 'student_confirmed_at' => null]);
            $request->update(['request_status' => 'reschedule_requested']);
            $case->update(['case_status' => 'reschedule_requested']);
            $this->record($request, $case, $current, $student, 'reschedule_requested', 'Reschedule requested', $before,
                $data['reason'], 'student_visible', ['requested_date' => $data['requested_date'], 'requested_time' => $data['requested_time'] ?? null]);
        });
    }

    public function rejectReschedule(AppointmentSchedule $appointment, User $provider, string $reason, int $expectedRevision): void
    {
        $this->withLockedCase($appointment->consultationCase, function ($request, $case, $current) use ($appointment, $provider, $reason, $expectedRevision) {
            $this->authorizeProvider($appointment, $current, $case, $provider);
            app(HitlReviewService::class)->assertComplete($request);
            $this->assertAppointmentRevision($current, $expectedRevision);
            $this->assertOpen($case);
            abort_unless($current->status === 'reschedule_requested' && $current->scheduled_start->isFuture(),
                422, 'The original appointment is no longer available for confirmation.');
            $before = $this->snapshot($request, $case, $current);
            $current->update(['revision' => $current->revision + 1, 'status' => 'pending_student_confirmation', 'reschedule_decision_note' => $reason,
                'student_confirmed_at' => null, 'requested_date' => null, 'requested_time' => null]);
            $request->update(['request_status' => 'schedule_proposed']);
            $case->update(['case_status' => 'scheduled']);
            $this->record($request, $case, $current, $provider, 'reschedule_declined', 'Original schedule proposed again', $before, $reason, 'student_visible');
        });
    }

    public function cancel(AppointmentSchedule $appointment, User $student, string $reason, int $expectedRevision): void
    {
        $this->withLockedCase($appointment->consultationCase, function ($request, $case, $current) use ($appointment, $student, $reason, $expectedRevision) {
            $this->authorizeStudent($appointment, $current, $case, $student);
            $this->assertAppointmentRevision($current, $expectedRevision);
            $this->assertOpen($case);
            abort_unless(in_array($current->status, self::ACTIVE_APPOINTMENTS, true) && $current->scheduled_start->isFuture(),
                422, 'This appointment cannot be cancelled.');
            $before = $this->snapshot($request, $case, $current);
            $this->cancelCurrent($current, $reason);
            $isFollowUp = $current->meeting_number > 1;
            $request->update(['request_status' => $isFollowUp ? 'follow_up' : 'cancelled']);
            // A referral still needs its own recipient's decision; cancellation does not close that work.
            $hasReferrals = $this->hasActiveReferrals($case);
            $hasPlans = $this->hasActivePlans($case);
            $hasOfficeWork = app(OfficeRecordService::class)->hasOutstandingForCase($case);
            $case->update(['case_status' => $hasReferrals ? 'referred' : ($isFollowUp || $hasPlans || $hasOfficeWork ? 'in_progress' : 'cancelled'),
                'closed_at' => $isFollowUp || $hasReferrals || $hasPlans || $hasOfficeWork ? null : now()]);
            $this->record($request, $case, $current, $student, 'appointment_cancelled', 'Appointment cancelled', $before, $reason, 'student_visible');
        });
    }

    public function attendance(AppointmentSchedule $appointment, User $provider, string $outcome, string $reason, int $expectedRevision): void
    {
        $this->withLockedCase($appointment->consultationCase, function ($request, $case, $current) use ($appointment, $provider, $outcome, $reason, $expectedRevision) {
            $this->authorizeProvider($appointment, $current, $case, $provider);
            app(HitlReviewService::class)->assertComplete($request);
            $this->assertAppointmentRevision($current, $expectedRevision);
            $this->assertOpen($case);
            abort_unless(in_array($outcome, ['completed', 'no_show'], true) && $current->status === 'confirmed'
                && $current->scheduled_end->lte(now()), 422, 'Attendance is available after a confirmed appointment ends.');
            $before = $this->snapshot($request, $case, $current);
            $current->update(['revision' => $current->revision + 1, 'status' => $outcome, 'completed_at' => $outcome === 'completed' ? now() : null]);
            $request->update(['request_status' => $outcome]);
            $case->update(['case_status' => $this->hasActiveReferrals($case) ? 'referred' : ($outcome === 'completed' ? 'in_progress' : 'awaiting_student'), 'closed_at' => null]);
            $this->record($request, $case, $current, $provider, 'attendance_'.$outcome,
                $outcome === 'completed' ? 'Consultation completed' : 'Student marked absent', $before, $reason, 'student_visible');
        });
    }

    public function updateCase(ConsultationCase $case, User $actor, string $status, ?string $reason, int $expectedRevision, int $expectedHeadId): void
    {
        $this->withLockedCase($case, function ($request, $locked, $appointment, $participants) use ($actor, $status, $reason, $expectedRevision, $expectedHeadId) {
            $actor = $participants->get($actor->id);
            abort_unless($actor && ! $actor->trashed() && $actor->account_status === 'active', 403);
            abort_unless(CaseAccess::canManage($locked, $actor), 403);
            $this->assertAppointmentHead($appointment, $expectedHeadId, $expectedRevision);
            $this->assertOpen($locked);
            app(ClarificationService::class)->assertNoPending($request);
            $closing = in_array($status, ['resolved', 'closed', 'rejected'], true);
            app(HitlReviewService::class)->assertComplete($request, 'case_status', $status === 'rejected');
            if ($closing && mb_strlen(trim($reason ?? '')) < 5) {
                throw ValidationException::withMessages(['resolution_summary' => 'Enter a reason with at least 5 characters.']);
            }
            $hasReferrals = $this->hasActiveReferrals($locked);
            if ($closing && $hasReferrals) {
                throw ValidationException::withMessages(['case_status' => 'Resolve active referrals before closing this case.']);
            }
            if ($closing && $this->hasActivePlans($locked)) {
                throw ValidationException::withMessages(['case_status' => 'Complete or cancel outstanding action plans before closing this case.']);
            }
            if ($closing && app(OfficeRecordService::class)->hasOutstandingForCase($locked)) {
                throw ValidationException::withMessages(['case_status' => 'Complete or cancel outstanding office records before closing this case.']);
            }
            if ($closing && $appointment?->status === 'confirmed' && ! $appointment->scheduled_start->isFuture()) {
                throw ValidationException::withMessages(['case_status' => 'Record attendance before closing this case.']);
            }
            if (! $closing) {
                abort_unless(in_array($status, ['open', 'in_progress', 'awaiting_student'], true) || $status === $locked->case_status,
                    422, 'This status is controlled by its workflow action.');
                if ($status !== $locked->case_status && ($hasReferrals || ($appointment && in_array($appointment->status, self::ACTIVE_APPOINTMENTS, true)))) {
                    throw ValidationException::withMessages(['case_status' => 'Update the active appointment or referral first.']);
                }
            }
            $before = $this->snapshot($request, $locked, $appointment);
            if ($closing && $appointment && in_array($appointment->status, self::ACTIVE_APPOINTMENTS, true)) {
                $this->cancelCurrent($appointment, 'Case closed by authorized staff.');
            }
            $locked->update(['case_status' => $status, 'resolution_summary' => $reason, 'closed_at' => $closing ? now() : null]);
            if ($closing) {
                $request->update(['request_status' => $status === 'rejected' ? 'rejected' : 'completed',
                    'rejection_reason' => $status === 'rejected' ? $reason : $request->rejection_reason]);
            }
            $this->record($request, $locked, $appointment, $actor, $closing ? 'case_closed' : 'case_status_updated',
                'Case '.str_replace('_', ' ', $status), $before, $reason);
        }, [$actor->id]);
    }

    public function reopen(ConsultationCase $case, User $actor, string $reason, int $expectedRevision, int $expectedHeadId): void
    {
        $this->withLockedCase($case, function ($request, $locked, $appointment, $participants) use ($actor, $reason, $expectedRevision, $expectedHeadId) {
            $actor = $participants->get($actor->id);
            abort_unless($actor && ! $actor->trashed() && $actor->account_status === 'active', 403);
            abort_unless(CaseAccess::canManage($locked, $actor), 403);
            app(HitlReviewService::class)->assertComplete($request);
            $this->assertAppointmentHead($appointment, $expectedHeadId, $expectedRevision);
            abort_unless(in_array($locked->case_status, self::TERMINAL_CASES, true), 422, 'This case is already open.');
            abort_if($appointment && in_array($appointment->status, self::ACTIVE_APPOINTMENTS, true), 422,
                'Resolve the existing appointment before reopening this legacy case.');
            $before = $this->snapshot($request, $locked, $appointment);
            $previousResolution = $locked->resolution_summary;
            $locked->update(['case_status' => 'in_progress', 'closed_at' => null, 'resolution_summary' => null]);
            $request->update(['request_status' => 'follow_up', 'rejection_reason' => null]);
            $this->record($request, $locked, $appointment, $actor, 'case_reopened', 'Case reopened for follow-up', $before, $reason,
                metadata: ['previous_resolution' => $previousResolution]);
        }, [$actor->id]);
    }

    private function cancelCurrent(AppointmentSchedule $appointment, string $reason): void
    {
        $appointment->update(['revision' => $appointment->revision + 1, 'status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason,
            'student_confirmed_at' => null, 'requested_date' => null, 'requested_time' => null]);
    }

    private function hasActivePlans(ConsultationCase $case): bool
    {
        return \App\Models\CaseActionPlan::where('consultation_case_id', $case->id)
            ->whereIn('status', ['draft', 'published'])->lockForUpdate()->get()->isNotEmpty();
    }

    private function hasActiveReferrals(ConsultationCase $case): bool
    {
        return $case->referrals()->whereIn('status', ['pending', 'accepted', 'in_progress'])->lockForUpdate()->get()->isNotEmpty();
    }

    private function authorizeStudent(AppointmentSchedule $bound, ?AppointmentSchedule $current, ConsultationCase $case, User $student): void
    {
        $student = User::whereKey($student->id)->where('account_status', 'active')->first();
        abort_unless($student, 403);
        abort_unless($current && $current->id === $bound->id && $student->isStudent() && $current->student_id === $student->id && $case->student_id === $student->id, 403);
    }

    private function authorizeProvider(AppointmentSchedule $bound, ?AppointmentSchedule $current, ConsultationCase $case, User $provider): void
    {
        $provider = User::whereKey($provider->id)->where('account_status', 'active')->first();
        abort_unless($provider && $provider->hasRole(User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO), 403);
        abort_unless($current && $current->id === $bound->id && $current->provider_user_id === $provider->id && CaseAccess::canManage($case, $provider), 403);
    }
}
