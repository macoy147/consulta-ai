<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class AuditService
{
    public const ACTIONS = [
        'account.registered', 'account.registered_google', 'account.google_linked', 'account.google_login_rejected',
        'account.google_conflict', 'account.google_domain_rejected', 'account.login_succeeded', 'account.login_failed', 'account.login_throttled',
        'account.login_inactive', 'account.logged_out', 'account.profile_updated', 'account.password_changed',
        'account.created', 'account.updated', 'account.status_changed', 'account.deleted',
        'account.password_reset', 'account.email_verified', 'academic.intake_updated', 'academic.adviser_updated',
        'academic.term_created', 'academic.term_updated', 'academic.subject_created', 'academic.subject_updated',
        'academic.offering_created', 'academic.offering_updated', 'academic.instructor_assigned', 'academic.enrollment_verified',
        'academic.study_load_submitted', 'academic.study_load_approved', 'academic.study_load_returned',
        'availability.created', 'availability.deleted', 'request.created', 'note.created',
        'request.clarification_requested', 'request.clarification_responded', 'request.clarification_cancelled',
        'case.appointment_proposed', 'case.appointment_replaced', 'case.appointment_confirmed', 'case.reschedule_requested',
        'case.reschedule_declined', 'case.appointment_cancelled', 'case.attendance_completed', 'case.attendance_no_show',
        'case.case_closed', 'case.case_status_updated', 'case.case_reopened', 'case.assessment_accepted',
        'case.assessment_modified', 'case.assessment_rejected', 'case.safety_exception_recorded', 'case.referral_created', 'case.referral_updated',
        'report.exported', 'scheduling.policy_updated',
        'office_record.created', 'office_record.updated', 'office_record.published', 'office_record.completed', 'office_record.cancelled',
        'case.action_plan_created', 'case.action_plan_updated', 'case.action_plan_published',
        'case.action_plan_acknowledged', 'case.action_plan_task_completed', 'case.action_plan_task_cancelled', 'case.action_plan_retired',
    ];

    private const SUBJECTS = [
        'App\\Models\\SchedulingPolicy' => 'scheduling_policy',
        'App\\Models\\User' => 'user', 'App\\Models\\AcademicTerm' => 'academic_term',
        'App\\Models\\Subject' => 'subject', 'App\\Models\\ClassOffering' => 'class_offering',
        'App\\Models\\StudyLoad' => 'study_load', 'App\\Models\\ConsultationRequest' => 'consultation_request',
        'App\\Models\\ConsultationCase' => 'consultation_case', 'App\\Models\\CaseNote' => 'case_note',
        'App\\Models\\FacultyAvailability' => 'availability',
        'App\\Models\\OfficeCaseRecord' => 'office_case_record',
        'App\\Models\\IntakeRoute' => 'intake_route',
        'App\\Models\\StudentAdviserAssignment' => 'student_adviser_assignment',
    ];

    private const STATUSES = ['active', 'inactive', 'deleted', 'open', 'in_progress', 'awaiting_student', 'scheduled',
        'schedule_proposed', 'appointment_confirmed', 'pending_student_confirmation', 'confirmed', 'reschedule_requested',
        'rescheduled', 'completed', 'no_show', 'cancelled', 'referred', 'resolved', 'closed', 'rejected', 'follow_up',
        'awaiting_response', 'answered', 'pending', 'accepted', 'declined', 'returned', 'faculty_review', 'submitted', 'enrolled', 'dropped', 'verified', 'upcoming', 'unverified', 'draft', 'published'];

    public function log(string $action, ?User $actor = null, ?Model $subject = null, array $facts = []): AuditLog
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException('Unsupported audit action.');
        }
        if ($subject && ! isset(self::SUBJECTS[$subject::class])) {
            throw new InvalidArgumentException('Unsupported audit subject.');
        }

        return AuditLog::create([
            'actor_user_id' => $actor?->getKey(),
            'actor_role' => $actor && in_array($actor->role, User::ROLES, true) ? $actor->role : null,
            'category' => explode('.', $action)[0], 'action' => $action,
            'subject_type' => $subject ? self::SUBJECTS[$subject::class] : null, 'subject_id' => $subject?->getKey(),
            'facts' => $this->safeFacts($facts), 'occurred_at' => now('UTC'),
        ]);
    }

    private function safeFacts(array $facts): array
    {
        $safe = [];
        foreach ($facts as $key => $value) {
            if ($key === 'faculty_user_id' && $value === null) {
                $safe[$key] = null;
            } elseif (in_array($key, ['previous_status', 'status', 'account_status', 'case_status', 'appointment_status'], true)
                && is_string($value) && in_array($value, self::STATUSES, true)) {
                $safe[$key] = $value;
            } elseif (in_array($key, ['role', 'assigned_role'], true) && in_array($value, User::ROLES, true)) {
                $safe[$key] = $value;
            } elseif ($key === 'visibility_scope' && in_array($value, ['student_visible', 'case_team', 'private', 'restricted', 'office_only'], true)) {
                $safe[$key] = $value;
            } elseif ($key === 'is_active' && is_bool($value)) {
                $safe[$key] = $value;
            } elseif ($key === 'intake_mode' && in_array($value, ['single_eligible', 'assigned', 'disabled'], true)) {
                $safe[$key] = $value;
            } elseif ($key === 'adviser_mode' && in_array($value, ['assigned', 'global_default'], true)) {
                $safe[$key] = $value;
            } elseif ($key === 'initiation_source' && in_array($value, ['student', 'faculty'], true)) {
                $safe[$key] = $value;
            } elseif ($key === 'source_kind' && in_array($value, ['authorized_manual_entry', 'ocr_review'], true)) {
                $safe[$key] = $value;
            } elseif (in_array($key, ['initiated_by', 'clarification_id', 'academic_term_id', 'faculty_user_id', 'student_user_id', 'assigned_user_id', 'case_event_id', 'item_count', 'dropped_count', 'case_count', 'referral_count', 'office_record_id', 'record_revision'], true)
            && (is_int($value) || is_string($value)) && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false) {
                $safe[$key] = (int) $value;
            } elseif (in_array($key, ['from', 'to'], true) && is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                $safe[$key] = $value;
            } elseif (array_key_exists(str_starts_with($key, 'previous_') ? substr($key, 9) : $key, SchedulingPolicyService::DEFAULTS)
            && is_int($value) && $value >= 1 && $value <= 168) {
                $safe[$key] = $value;
            } elseif ($key === 'auth_method' && in_array($value, ['local', 'google', 'hybrid'], true)) {
                $safe[$key] = $value;
            } elseif ($key === 'rejection_reason' && in_array($value, ['unverified_email', 'domain_not_allowed', 'google_sub_conflict', 'invalid_state', 'cancelled', 'provider_error'], true)) {
                $safe[$key] = $value;
            } elseif ($key === 'changed_fields' && is_array($value)) {
                $safe[$key] = array_values(array_unique(array_filter($value, fn ($field) => is_string($field) && in_array($field,
                    ['name', 'display_name', 'contact_number', 'position_title', 'office_location', 'notification_email_enabled', 'role', 'account_status', 'password', 'email', 'institutional_id', 'office_type', 'department_name', 'google_sub', 'auth_provider', 'has_local_password'], true))));
            }
        }

        return $safe;
    }
}
