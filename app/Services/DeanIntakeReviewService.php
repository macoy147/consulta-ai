<?php

namespace App\Services;

use App\Models\AiTriageLog;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class DeanIntakeReviewService extends OfficeIntakeReviewService
{
    protected const ROLE = User::ROLE_DEAN;
    protected const REQUEST_TYPE = 'policy';
    protected const CATEGORY_CODE = 'policy_exception';
    protected const ACCEPT_REASON = 'Dean accepted the policy category and suggested priority.';

    /** A department-visible manager cannot substitute for the assigned Dean's initial review. */
    public function assertInitialReviewComplete(ConsultationRequest $request, ConsultationCase $case, ?User $owner): void
    {
        if ($case->assigned_role !== User::ROLE_DEAN || $request->request_type !== 'policy'
            || $case->case_status !== 'open' || $request->request_status !== 'submitted'
            || $case->current_appointment_id || $case->appointments()->exists() || $case->referrals()->exists()) return;
        if (! $case->assigned_user_id || (int) $case->assigned_user_id !== (int) $request->assigned_faculty_id
            || (int) $case->consultation_request_id !== (int) $request->id
            || (int) $case->student_id !== (int) $request->student_id) return;
        $assessment = AiTriageLog::where('consultation_request_id', $request->id)->lockForUpdate()->first();
        if (! $this->awaiting($case, $request, $assessment)) return;
        // This row was locked with the participants, before request/case/assessment locks.
        // Missing or stale ownership never converts a real pending review to a legacy exemption.
        abort_unless($owner && (int) $owner->id === (int) $case->assigned_user_id
            && ! $owner->trashed() && $owner->isDean() && $owner->account_status === 'active', 403);
        throw ValidationException::withMessages(['case_status' => 'The assigned Dean must review the pending assessment before changing the case status.']);
    }
}
