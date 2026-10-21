<?php

namespace App\Services;

use App\Models\AiTriageLog;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class GuidanceIntakeReviewService extends OfficeIntakeReviewService
{
    protected const ROLE = User::ROLE_GUIDANCE_SAO;
    protected const REQUEST_TYPE = 'welfare';
    protected const CATEGORY_CODE = 'student_welfare';
    protected const ACCEPT_REASON = 'Guidance accepted the welfare category and suggested priority.';

    /** Narrow initial-intake guard: no new restriction on manual cases, referrals or historical work. */
    public function assertInitialReviewComplete(ConsultationRequest $request, ConsultationCase $case, ?User $actor, int $actorId): void
    {
        if ($case->assigned_role !== User::ROLE_GUIDANCE_SAO || (int) $case->assigned_user_id !== $actorId
            || $request->request_type !== 'welfare' || $case->case_status !== 'open'
            || $request->request_status !== 'submitted' || $case->current_appointment_id
            || $case->appointments()->exists() || $case->referrals()->exists()) return;
        // A stale actor is a permission failure, not a legacy-record compatibility exemption.
        abort_unless($actor && ! $actor->trashed() && $actor->isGuidanceSao() && $actor->account_status === 'active', 403);
        if (! $this->owns($case, $request, $actor)) return;
        $assessment = AiTriageLog::where('consultation_request_id', $request->id)->lockForUpdate()->first();
        if ($this->awaiting($case, $request, $assessment)) {
            throw ValidationException::withMessages(['case_status' => 'Review the pending assessment before changing the case status.']);
        }
    }

}
