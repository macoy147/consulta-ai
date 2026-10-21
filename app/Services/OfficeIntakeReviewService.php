<?php

namespace App\Services;

use App\Models\AiTriageLog;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Support\CaseAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Shared transaction for the two explicit office-intake review paths. */
abstract class OfficeIntakeReviewService
{
    protected const ROLE = '';
    protected const REQUEST_TYPE = '';
    protected const CATEGORY_CODE = '';
    protected const ACCEPT_REASON = '';

    public function forCase(ConsultationCase $case, User $actor): ?array
    {
        $fresh = User::whereKey($actor->id)->first();
        $request = $case->request;
        if (! $fresh || ! $request || ! $this->owns($case, $request, $fresh)) return null;
        $assessment = $request->triageLog;
        if (! $this->awaiting($case, $request, $assessment)) return null;
        return ['assessment' => $assessment, 'revision' => $this->revision($case, $request, $assessment)];
    }

    public function review(ConsultationCase $case, User $actor, array $input): void
    {
        $data = Validator::make($input, [
            'decision' => ['required', Rule::in(['accepted', 'modified'])],
            'priority' => ['required', Rule::in(['Low', 'Normal', 'High', 'Urgent'])],
            'review_notes' => ['required_if:decision,modified', 'nullable', 'string', 'min:5', 'max:500'],
            'assessment_revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ])->validate();
        $lifecycle = app(CaseLifecycleService::class);
        $lifecycle->withLockedCase($case, function ($request, $locked, $appointment, $participants) use ($actor, $data, $lifecycle) {
            $fresh = $participants->get($actor->id);
            abort_unless($fresh && $this->owns($locked, $request, $fresh), 403);
            $assessment = AiTriageLog::where('consultation_request_id', $request->id)->lockForUpdate()->first();
            abort_unless($this->awaiting($locked, $request, $assessment), 409, 'This assessment is no longer awaiting review. Refresh the page.');
            abort_unless(hash_equals($this->revision($locked, $request, $assessment), $data['assessment_revision']),
                409, 'This assessment changed. Refresh the page and review the current details.');
            if ($data['decision'] === 'accepted' && $data['priority'] !== $assessment->suggested_priority) {
                throw ValidationException::withMessages(['priority' => 'Choose Modify priority to change the suggestion.']);
            }
            app(ClarificationService::class)->assertNoPending($request);
            $before = $lifecycle->snapshot($request, $locked, $appointment);
            $reviewBefore = $this->facts($locked, $request, $assessment);
            $reason = $data['decision'] === 'modified' ? $data['review_notes'] : static::ACCEPT_REASON;
            $request->update(['priority' => $data['priority'], 'reviewed_at' => now(), 'reviewed_by' => $fresh->id]);
            $locked->update(['priority' => $data['priority']]);
            $assessment->update(['review_status' => $data['decision'], 'reviewed_at' => now(),
                'reviewed_by' => $fresh->id, 'review_notes' => $reason]);
            $lifecycle->record($request, $locked, $appointment, $fresh, 'assessment_'.$data['decision'],
                'Assessment review recorded', $before, $reason, 'case_team',
                ['assessment_review' => ['before' => $reviewBefore, 'after' => $this->facts($locked, $request, $assessment)]]);
        });
    }

    protected function owns(ConsultationCase $case, ConsultationRequest $request, User $actor): bool
    {
        return ! $actor->trashed() && $actor->role === static::ROLE && $actor->account_status === 'active'
            && $case->assigned_role === static::ROLE && (int) $case->assigned_user_id === (int) $actor->id
            && (int) $request->assigned_faculty_id === (int) $actor->id
            && (int) $case->consultation_request_id === (int) $request->id
            && (int) $case->student_id === (int) $request->student_id && $request->request_type === static::REQUEST_TYPE
            && CaseAccess::canViewFull($case, $actor);
    }

    protected function awaiting(ConsultationCase $case, ConsultationRequest $request, ?AiTriageLog $assessment): bool
    {
        return $case->case_status === 'open' && $request->request_status === 'submitted'
            && ! $request->reviewed_at && ! $request->reviewed_by && $assessment && $assessment->review_status === 'pending'
            && ! $assessment->reviewed_at && ! $assessment->reviewed_by
            && $request->concernCategory?->category_code === static::CATEGORY_CODE
            && $assessment->suggestedCategory?->category_code === static::CATEGORY_CODE
            && in_array($assessment->suggested_priority, ['Low', 'Normal', 'High', 'Urgent'], true)
            && ! $case->current_appointment_id && ! $case->appointments()->exists() && ! $case->referrals()->exists();
    }

    protected function revision(ConsultationCase $case, ConsultationRequest $request, AiTriageLog $assessment): string
    {
        return hash('sha256', json_encode([$case->id, $case->assigned_user_id, $case->assigned_role, $case->case_status,
            $request->id, $request->assigned_faculty_id, $request->request_status, $request->request_type,
            $this->facts($case, $request, $assessment), $assessment->suggested_category_id, $assessment->suggested_priority], JSON_THROW_ON_ERROR));
    }

    protected function facts(ConsultationCase $case, ConsultationRequest $request, AiTriageLog $assessment): array
    {
        return ['assessment_id' => $assessment->id, 'category_id' => $request->concern_category_id,
            'request_priority' => $request->priority, 'case_priority' => $case->priority,
            'review_status' => $assessment->review_status, 'reviewed_by' => $assessment->reviewed_by,
            'reviewed_at' => $assessment->reviewed_at?->toIso8601String()];
    }
}
