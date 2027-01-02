<?php

namespace App\Services;

use App\Models\AppointmentSchedule;
use App\Models\CaseActionPlan;
use App\Models\CaseEvent;
use App\Models\ConsultationCase;
use App\Models\OfficeCaseRecord;
use App\Models\Referral;
use App\Models\StudyLoad;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\CaseAccess;
use App\Support\OfficeRecordAccess;
use App\Support\SchoolTime;
use Illuminate\Support\Str;

class NotificationService
{
    public function requestSubmitted(ConsultationCase $case): void
    {
        foreach ([$case->student_id, $case->assigned_user_id] as $id) {
            $user = User::find($id);
            if ($user && CaseAccess::canViewFull($case, $user)) {
                $this->deliver($user, 'request:'.$case->id, 'request',
                    $user->isStudent() ? ($case->request?->initiation_source === 'faculty' ? 'Consultation initiated' : 'Request submitted') : 'New consultation request',
                    'Open the request to view its current status.', $case);
            }
        }
    }

    public function caseEvent(CaseEvent $event): void
    {
        $case = $event->consultationCase;
        if ($event->appointment_id && (str_starts_with($event->event_type, 'appointment_')
            || str_starts_with($event->event_type, 'reschedule_') || str_starts_with($event->event_type, 'attendance_')
            || $event->event_type === 'case_closed')) {
            SystemNotification::where('appointment_id', $event->appointment_id)
                ->where('notification_type', 'appointment_reminder')->whereNull('invalidated_at')->update(['invalidated_at' => now()]);
        }
        if (in_array($event->event_type, ['referral_created', 'referral_updated'], true)) {
            $referral = Referral::where('consultation_case_id', $case->id)
                ->where('referral_number', $event->metadata['referral_number'] ?? '')->first();
            if (! $referral) {
                return;
            }
            $id = $event->event_type === 'referral_created' ? $referral->target_user_id : $referral->referred_by;
            $user = $id ? User::find($id) : null;
            if ($user && $user->id !== $event->actor_user_id
                && CaseAccess::scopeReferrals(Referral::whereKey($referral->id), $user)->exists()) {
                $this->deliver($user, 'event:'.$event->id, 'referral',
                    $event->event_type === 'referral_created' ? 'New referral' : 'Referral updated',
                    'Open the referral to review its current status.', $case, $event, $referral);
            }

            return;
        }
        $titles = [
            'appointment_proposed' => 'Appointment proposed', 'appointment_replaced' => 'Appointment schedule changed',
            'appointment_confirmed' => 'Appointment confirmed', 'reschedule_requested' => 'Reschedule requested',
            'reschedule_declined' => 'Original schedule proposed again', 'appointment_cancelled' => 'Appointment cancelled',
            'attendance_completed' => 'Consultation completed', 'attendance_no_show' => 'Attendance updated',
            'case_closed' => 'Case closed', 'case_reopened' => 'Case reopened', 'case_status_updated' => 'Case status updated',
            'assessment_modified' => 'Request reviewed', 'assessment_accepted' => 'Request reviewed',
        ];
        if (! isset($titles[$event->event_type])) {
            return;
        }
        $studentAllowed = $event->visibility_scope === 'student_visible'
            || in_array($event->event_type, ['case_closed', 'case_reopened', 'case_status_updated'], true);
        $ids = [$case->assigned_user_id];
        if ($studentAllowed) {
            $ids[] = $case->student_id;
        }
        foreach (array_unique(array_filter($ids)) as $id) {
            $user = User::find($id);
            if (! $user || $user->id === $event->actor_user_id || ! CaseAccess::canViewFull($case, $user)) {
                continue;
            }
            $this->deliver($user, 'event:'.$event->id, 'case', $titles[$event->event_type],
                'Open the case to view the update.', $case, $event);
        }
    }

    public function accountChanged(User $user, string $event, ?User $actor = null): void
    {
        $byAdmin = $actor !== null && $actor->id !== $user->id && $actor->isAdmin();
        $titles = [
            'profile_updated' => $byAdmin ? 'Account updated by administrator' : 'Profile updated',
            'password_changed' => 'Password changed',
            'account_created' => 'Account created',
            'account_status_changed' => $byAdmin ? 'Account status updated' : 'Account status updated',
            'account_deleted' => 'Account removed',
        ];
        if (! isset($titles[$event])) {
            throw new \InvalidArgumentException('Unsupported account notification.');
        }

        $message = match (true) {
            $byAdmin && $event === 'account_created' => 'An administrator created your CONSULTA.AI account.',
            $byAdmin && $event === 'account_status_changed' => 'An administrator updated your account status.',
            $byAdmin && $event === 'profile_updated' => 'An administrator updated your account details.',
            default => 'Your account details were updated.',
        };

        $this->deliver($user, 'account:'.Str::ulid(), 'account', $titles[$event], $message);
    }

    public function studyLoadSubmitted(StudyLoad $load, string $submissionId): void
    {
        $admins = User::where('role', User::ROLE_ADMIN)
            ->where('account_status', 'active')
            ->get();

        foreach ($admins as $admin) {
            $this->deliver(
                $admin,
                'study-load-submitted:'.$load->id.':'.$submissionId,
                'study_load',
                'Study-load submission awaiting review',
                'A student submitted a study load for institutional verification.'
            );
        }
    }

    public function studyLoadReviewed(StudyLoad $load, string $submissionId, string $decision): void
    {
        if (! in_array($decision, ['approved', 'returned'], true)) {
            throw new \InvalidArgumentException('Unsupported study-load notification decision.');
        }

        $student = User::find($load->student_user_id);
        if (! $student || ! $student->isStudent()) {
            return;
        }

        $title = $decision === 'approved' ? 'Study load verified' : 'Study load returned for correction';
        $message = $decision === 'approved'
            ? 'An administrator verified your study load for the current academic term.'
            : 'An administrator returned your study-load submission with review notes.';

        $this->deliver(
            $student,
            'study-load-'.$decision.':'.$load->id.':'.$submissionId,
            'study_load',
            $title,
            $message
        );
    }

    public function actionPlanChanged(CaseActionPlan $plan, User $actor, string $type, CaseEvent $event): void
    {
        if (! $plan->published_at) {
            return;
        }
        $titles = ['published' => 'Action plan published', 'acknowledged' => 'Action plan acknowledged',
            'task_completed' => 'Action plan updated', 'task_cancelled' => 'Action plan updated', 'retired' => 'Action plan cancelled'];
        if (! isset($titles[$type])) {
            return;
        }
        $case = $plan->consultationCase;
        $ids = [$case->assigned_user_id, $plan->created_by];
        if ($type !== 'acknowledged') {
            $ids[] = $case->student_id;
        }
        foreach (array_unique(array_filter($ids)) as $id) {
            $recipient = User::find($id);
            if (! $recipient || $recipient->id === $actor->id) {
                continue;
            }
            $allowed = $recipient->isStudent()
                ? $recipient->id === $case->student_id
                : CaseAccess::canManage($case, $recipient);
            if ($allowed) {
                $this->deliver($recipient, 'plan-event:'.$event->id, 'action_plan', $titles[$type],
                    'Open the case to review the action plan.', $case, $event);
            }
        }
    }

    public function officeRecordChanged(OfficeCaseRecord $record, User $actor, string $type, ?CaseEvent $event = null): void
    {
        if (! $record->published_at || ! in_array($type, ['published', 'completed', 'cancelled'], true)) {
            return;
        }
        $case = ConsultationCase::findOrFail($record->consultation_case_id);
        $record->setRelation('referral', $record->referral_id ? Referral::find($record->referral_id) : null);
        $ids = [];
        if (filled($record->student_summary)) {
            $ids[] = $case->student_id;
        }
        if (filled($record->staff_summary)) {
            $ids[] = $case->assigned_user_id;
            if ($record->referral) {
                $ids[] = $record->referral->referred_by;
            }
        }
        $titles = ['published' => 'Office record published', 'completed' => 'Office follow-up completed', 'cancelled' => 'Office record cancelled'];
        foreach (array_unique(array_filter($ids)) as $id) {
            $recipient = User::find($id);
            if (! $recipient || $recipient->id === $actor->id) {
                continue;
            }
            $allowed = $recipient->isStudent()
                ? $recipient->id === $case->student_id && filled($record->student_summary)
                : filled($record->staff_summary) && OfficeRecordAccess::canReadStaffSummary($case, $record, $recipient);
            if (! $allowed) {
                continue;
            }
            $referral = CaseAccess::canViewFull($case, $recipient) ? null : $record->referral;
            if (! $referral && ! CaseAccess::canViewFull($case, $recipient)) {
                continue;
            }
            $this->deliver($recipient, 'office-record:'.$record->id.':'.$record->revision, 'office_record', $titles[$type],
                'Open the case to review the office update.', $case, $event, $referral);
        }
    }

    public function sendDueReminders(): int
    {
        $delivered = 0;
        // One fresh snapshot per run; a concurrent policy change applies to the next run.
        $hours = app(SchedulingPolicyService::class)->current()->appointment_reminder_hours;
        AppointmentSchedule::where('status', 'confirmed')->where('scheduled_start', '>', now())
            ->whereHas('consultationCase', fn ($case) => $case->whereColumn('consultation_cases.current_appointment_id', 'appointments.id'))
            ->where('scheduled_start', '<=', now()->addHours($hours))->orderBy('id')->chunkById(100, function ($appointments) use (&$delivered, $hours) {
                foreach ($appointments as $appointment) {
                    $case = $appointment->consultationCase;
                    if (! $case) {
                        continue;
                    }
                    $delivered += app(CaseLifecycleService::class)->withLockedCase($case, function ($request, $case, $current) use ($hours, $appointment) {
                        if (! $current || $current->id !== $appointment->id || $current->status !== 'confirmed' || ! $current->scheduled_start->isFuture()
                            || $current->scheduled_start->gt(now()->addHours($hours))
                            || in_array($case->case_status, CaseLifecycleService::TERMINAL_CASES, true)
                            || $current->student_id !== $case->student_id || $current->provider_user_id !== $case->assigned_user_id) {
                            return 0;
                        }
                        if (User::whereIn('id', [$current->student_id, $current->provider_user_id])
                            ->where('account_status', 'active')->count() !== 2) {
                            return 0;
                        }
                        $revision = CaseEvent::where('appointment_id', $current->id)
                            ->where('event_type', 'appointment_confirmed')->max('id') ?? 0;
                        $key = 'reminder:'.hash('sha256', implode('|', [$current->id, $revision,
                            $current->scheduled_start->toIso8601String(), $current->scheduled_end->toIso8601String(),
                            $current->student_confirmed_at?->toIso8601String(), $current->student_id, $current->provider_user_id]));
                        $count = 0;
                        foreach (array_unique([$current->student_id, $current->provider_user_id]) as $id) {
                            $user = User::find($id);
                            if (! $user || ! CaseAccess::canViewFull($case, $user)) {
                                continue;
                            }
                            $notice = $this->deliver($user, $key, 'appointment_reminder', 'Upcoming appointment',
                                'Your confirmed appointment starts '.SchoolTime::display($current->scheduled_start, 'M d, Y g:i A').' Philippine time (UTC+8)'.'.',
                                $case, appointment: $current);
                            if ($notice?->wasRecentlyCreated) {
                                $count++;
                            }
                        }

                        return $count;
                    });
                }
            });

        return $delivered;
    }

    public function aftercareReminder(User $user, string $key, string $type, string $title, string $message,
        ConsultationCase $case, ?Referral $referral = null): ?SystemNotification
    {
        if (! in_array($type, AftercareReminderService::TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported aftercare reminder.');
        }

        return $this->deliver($user, $key, $type, $title, $message, $case, referral: $referral);
    }

    private function deliver(User $user, string $key, string $type, string $title, string $message,
        ?ConsultationCase $case = null, ?CaseEvent $event = null, ?Referral $referral = null,
        ?AppointmentSchedule $appointment = null): ?SystemNotification
    {
        if ($user->account_status !== 'active' || $user->trashed() || ! in_array($user->role, User::ROLES, true)) {
            return null;
        }

        return SystemNotification::firstOrCreate(['delivery_key' => $key.':'.$user->id.':'.$user->role], [
            'user_id' => $user->id, 'recipient_role' => $user->role, 'notification_type' => $type,
            'title' => $title, 'message' => $message, 'consultation_case_id' => $case?->id,
            'case_event_id' => $event?->id, 'referral_id' => $referral?->id,
            'appointment_id' => $appointment?->id ?? $event?->appointment_id, 'delivered_at' => now(),
        ]);
    }
}
