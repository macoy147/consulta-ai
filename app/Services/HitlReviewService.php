<?php

namespace App\Services;

use App\Models\{AiTriageLog, ConsultationCase, ConsultationRequest, HitlRecord, Referral, RoutingDecision, User};
use App\Support\CaseAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\{Rule, ValidationException};

/** Initial delivery is not a category, priority or routing approval. Call writers under case locks. */
class HitlReviewService
{
    public static function initialComplete(ConsultationRequest $request): bool
    {
        $assessment = $request->triageLog;
        if (! $assessment) return $request->initiation_source === null; // Existing genuinely manual records only.
        return in_array($assessment->review_status, ['accepted', 'modified'], true)
            && $assessment->reviewed_by && $assessment->reviewed_at && $request->reviewed_at
            && (int) $request->reviewed_by === (int) $assessment->reviewed_by
            && $request->concern_category_id !== null && in_array($request->priority, ['Low', 'Normal', 'High', 'Urgent'], true);
    }

    public function assertComplete(ConsultationRequest $request, string $field = 'case_status', bool $rejection = false): void
    {
        $request->unsetRelation('triageLog');
        $assessment = $request->triageLog;
        if ($rejection && $assessment?->review_status === 'rejected' && $assessment->reviewed_at && $assessment->reviewed_by
            && $request->reviewed_at && $request->reviewed_by && (int) $assessment->reviewed_by === (int) $request->reviewed_by) return;
        if (! self::initialComplete($request) || ($assessment?->priority_ai_payload && ! $assessment->priority_ai_review)) {
            $case = $request->consultationCase;
            $owner = User::whereKey($request->assigned_faculty_id)->first();
            abort_unless($owner && $owner->account_status === 'active' && $owner->role === $case?->assigned_role, 403);
            throw ValidationException::withMessages([$field => 'An authorized owner must review the pending category, priority and intake route before this action.']);
        }
    }

    public function authorizeOwner(ConsultationRequest $request, ConsultationCase $case, ?User $actor): void
    {
        $this->authorizeManager($case, $actor);
        abort_unless((int) $request->assigned_faculty_id === (int) $actor->id
            && (int) $case->assigned_user_id === (int) $actor->id && $case->assigned_role === $actor->role, 403);
    }

    private function authorizeManager(ConsultationCase $case, ?User $actor): void
    {
        abort_unless($actor && ! $actor->trashed() && $actor->account_status === 'active'
            && $actor->hasRole(User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO)
            && CaseAccess::canManage($case, $actor), 403);
    }

    public function revision(ConsultationRequest $request, ConsultationCase $case): string
    {
        // Fresh queries also protect against cached route-model relations and changed AI evidence.
        return hash('sha256', json_encode([$request->getAttributes(), $case->getAttributes(),
            $request->triageLog()->first()?->getAttributes(), $request->routingDecisions()->orderBy('id')->get()->toArray(),
            $case->appointments()->orderBy('id')->get()->toArray(), $case->referrals()->orderBy('id')->get()->toArray(),
            app(ClarificationService::class)->headState($request)], JSON_THROW_ON_ERROR));
    }

    public function assertRevision(ConsultationRequest $request, ConsultationCase $case, mixed $revision): void
    {
        abort_unless(is_string($revision) && hash_equals($this->revision($request, $case), $revision), 409,
            'The assessment changed. Refresh the page before recording a disposition.');
    }

    public function evidence(?AiTriageLog $assessment): ?array
    {
        if (! $assessment) return null;
        return ['initial' => $assessment->getAttributes(), 'priority_ai_payload' => $assessment->priority_ai_payload,
            'priority_ai_review' => $assessment->priority_ai_review];
    }

    public function append(ConsultationRequest $request, User $actor, string $kind, array $payload): HitlRecord
    {
        return HitlRecord::create(['consultation_request_id' => $request->id, 'actor_user_id' => $actor->id,
            'kind' => $kind, 'input_sha256' => hash('sha256', $request->concern_description),
            'payload' => $payload, 'created_at' => now('UTC')]);
    }

    public function recordInitial(ConsultationRequest $request, ConsultationCase $case, User $actor,
        string $decision, ?int $categoryId, ?string $priority, string $reason, ?string $revision = null): void
    {
        $this->authorizeOwner($request, $case, $actor);
        $assessment = AiTriageLog::where('consultation_request_id', $request->id)->lockForUpdate()->firstOrFail();
        abort_unless($assessment->review_status === 'pending' && ! $assessment->reviewed_at && ! $assessment->reviewed_by
            && ! $request->reviewed_at && ! $request->reviewed_by, 409, 'This assessment was already reviewed.');
        if ($revision !== null) $this->assertRevision($request, $case, $revision);
        $before = ['category_id' => $request->concern_category_id, 'priority' => $request->priority, 'case_priority' => $case->priority];
        $evidence = $this->evidence($assessment);
        // A rejection disposes of the request; it does not approve the suggested tags or route.
        if ($decision !== 'rejected') {
            abort_unless(in_array($decision, ['accepted', 'modified'], true) && $categoryId
                && in_array($priority, ['Low', 'Normal', 'High', 'Urgent'], true), 422);
            $request->update(['concern_category_id' => $categoryId, 'priority' => $priority]);
            $case->update(['priority' => $priority]);
            RoutingDecision::create(['consultation_request_id' => $request->id, 'routing_method' => 'human_validated',
                'target_role' => $case->assigned_role, 'target_user_id' => $case->assigned_user_id,
                'routing_reason' => 'Authorized owner confirmed the intake route.', 'is_final' => true,
                'validated_by' => $actor->id, 'validated_at' => now('UTC')]);
        }
        $request->update(['reviewed_at' => now('UTC'), 'reviewed_by' => $actor->id]);
        $assessment->update(['review_status' => $decision, 'reviewed_by' => $actor->id,
            'reviewed_at' => now('UTC'), 'review_notes' => $reason]);
        $request->setRelation('triageLog', $assessment);
        $this->append($request, $actor, 'initial_review', ['decision' => $decision, 'reason' => $reason,
            'revision' => $revision, 'evidence' => $evidence, 'before' => $before,
            'after' => ['category_id' => $request->concern_category_id, 'priority' => $request->priority,
                'case_priority' => $case->priority], 'route' => ['role' => $case->assigned_role, 'user_id' => $case->assigned_user_id,
                'validated' => $decision !== 'rejected']]);
    }

    /** Exception is scoped to this handoff action, never a general review bypass. */
    public function safetyDisposition(ConsultationRequest $request, ConsultationCase $case, User $actor, array $input, array $action): HitlRecord
    {
        $this->authorizeManager($case, $actor);
        foreach (['safety_reason', 'safety_procedure'] as $field) if (is_string($input[$field] ?? null)) $input[$field] = trim($input[$field]);
        $data = Validator::make($input, [
            'safety_exception' => ['required', 'accepted'], 'safety_reason' => ['required', 'string', 'min:10', 'max:1000'],
            'safety_procedure' => ['required', 'string', 'min:5', 'max:255'], 'assessment_revision' => ['required', 'string', 'size:64'],
        ])->validate();
        $this->assertRevision($request, $case, $data['assessment_revision']);
        return $this->append($request, $actor, 'safety_exception', ['disposition' => 'immediate_safety_handoff',
            'reason' => $data['safety_reason'], 'institutional_procedure' => $data['safety_procedure'],
            'revision' => $data['assessment_revision'], 'action' => $action, 'evidence' => $this->evidence($request->triageLog),
            'category_priority_approved' => false]);
    }

    public function acknowledgeSafetyHandoff(ConsultationRequest $request, Referral $referral, User $actor, string $status): void
    {
        abort_unless(CaseAccess::canUpdateReferral($referral, $actor), 403);
        $origin = HitlRecord::where('consultation_request_id', $request->id)->where('kind', 'safety_exception')->get()
            ->first(fn ($record) => data_get($record->payload, 'action.referral_number') === $referral->referral_number
                && (int) data_get($record->payload, 'action.target_user_id') === (int) $actor->id);
        if (! $origin || ! in_array($status, ['accepted', 'in_progress', 'declined'], true)) {
            throw ValidationException::withMessages(['status' => 'Complete the pending assessment review before this referral action.']);
        }
        $this->append($request, $actor, 'safety_handoff_response', ['origin_record_id' => $origin->id,
            'referral_number' => $referral->referral_number, 'disposition' => $status,
            'reason' => 'Named recipient explicitly '.$status.' the immediate safety handoff.',
            'institutional_procedure' => $origin->payload['institutional_procedure'], 'category_priority_approved' => false]);
    }
}
