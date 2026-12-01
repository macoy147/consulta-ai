<?php

namespace App\Services;

use App\Models\AiTriageLog;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\User;
use App\Models\HitlRecord;
use App\Support\CaseAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PriorityAiReviewService
{
    public function __construct(private readonly PriorityAiService $ai, private readonly CaseLifecycleService $lifecycle) {}

    public function current(ConsultationRequest $request, User $actor): array
    {
        $this->authorize($request, $actor, false);
        $assessment = $request->triageLog;
        $payload = $assessment ? $this->activePayload($assessment) : null;
        $stale = $payload && ($payload['input_sha256'] ?? null) !== hash('sha256', $request->concern_description);
        $decision = $assessment?->priority_ai_review;
        $blocked = $this->reviewBlockReason($request);
        $reviewer = $decision ? User::withTrashed()->find($decision['reviewed_by'] ?? null) : null;
        // Evidence is only visible to the assigned faculty, never to a browser-accessible model port.
        return ['revision' => $assessment?->priority_ai_revision ?? 0,
            'suggestion' => $payload, 'faculty_decision' => $decision,
            'reviewer_name' => $decision ? ($reviewer?->name ?? 'Reviewer unavailable') : null,
            'can_analyze' => (bool) config('priority_ai.enabled') && $assessment && ! $decision && ! $blocked,
            'can_review' => (bool) ($payload && ! $stale && ! $decision && ! $blocked),
            'review_block_reason' => $blocked,
            'manual_review_available' => (bool) ($payload && ! $stale && ! $decision && ! $blocked),
            'status' => $stale ? 'stale' : ($payload['status'] ?? (config('priority_ai.enabled') ? 'not_analyzed' : 'disabled'))];
    }

    public function analyze(ConsultationRequest $request, User $actor): array
    {
        $this->authorize($request, $actor);
        abort_unless(config('priority_ai.enabled'), 503, PriorityAiService::UNAVAILABLE);
        $assessment = $request->triageLog;
        abort_unless($assessment, 422, 'The assessment record is missing.');
        abort_if($assessment->priority_ai_review, 409, 'This priority was already validated.');
        $fingerprint = $this->fingerprint($request);
        $revision = (int) $assessment->priority_ai_revision;
        $hash = hash('sha256', $request->concern_description);
        $cached = $this->activePayload($assessment);
        if (($cached['status'] ?? null) === 'ok' && ($cached['input_sha256'] ?? null) === $hash) return $this->current($request, $actor);
        // No DB transaction/row lock while the model runs. Only stored description goes to AI.
        $result = $this->ai->classifyPriority($request->concern_description);
        return $this->lifecycle->withLockedCase($request->consultationCase, function ($locked, $case, $appointment, $participants) use ($actor, $fingerprint, $revision, $hash, $result) {
            $fresh = $participants->get($actor->id);
            abort_unless($fresh, 403);
            $this->authorize($locked, $fresh);
            abort_unless(hash_equals($fingerprint, $this->fingerprint($locked)), 409, 'The request changed. Refresh before analyzing.');
            $assessment = AiTriageLog::where('consultation_request_id', $locked->id)->lockForUpdate()->firstOrFail();
            abort_if($assessment->priority_ai_review || (int) $assessment->priority_ai_revision !== $revision, 409, 'A newer priority assessment exists.');
            app(HitlReviewService::class)->append($locked, $fresh, 'priority_evidence', [
                'previous_evidence' => app(HitlReviewService::class)->evidence($assessment),
                'result' => $result + ['input_sha256' => $hash], 'revision' => $revision + 1]);
            // Retain the original evidence column byte-for-byte. Later attempts are append-only.
            $changes = ['priority_ai_revision' => $revision + 1, 'priority_ai_generated_at' => now('UTC')];
            if ($assessment->priority_ai_payload === null) $changes['priority_ai_payload'] = $result + ['input_sha256' => $hash];
            $assessment->update($changes);
            $locked->setRelation('triageLog', $assessment);
            return $this->current($locked, $fresh);
        });
    }

    public function review(ConsultationRequest $request, User $actor, array $input): array
    {
        $this->authorize($request, $actor);
        $data = Validator::make($input, [
            'revision' => ['required', 'integer', 'min:1'], 'input_sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/'],
            'decision' => ['required', Rule::in(['accepted', 'modified', 'overridden', 'manual'])],
            'priority' => ['required', Rule::in(PriorityAiService::LABELS)],
            'possible_urgent' => ['required', 'boolean'],
            'review_notes' => ['nullable', 'required_unless:decision,accepted', 'string', 'min:5', 'max:500'],
        ])->validate();
        return $this->lifecycle->withLockedCase($request->consultationCase, function ($locked, $case, $appointment, $participants) use ($actor, $data) {
            $fresh = $participants->get($actor->id); abort_unless($fresh, 403);
            $this->authorize($locked, $fresh);
            $assessment = AiTriageLog::where('consultation_request_id', $locked->id)->lockForUpdate()->firstOrFail();
            $payload = $this->activePayload($assessment);
            abort_unless($payload && ! $assessment->priority_ai_review
                && (int) $assessment->priority_ai_revision === (int) $data['revision']
                && hash_equals($payload['input_sha256'], $data['input_sha256'])
                && hash_equals(hash('sha256', $locked->concern_description), $data['input_sha256']), 409, 'The priority assessment changed. Refresh before reviewing.');
            $hasAi = $payload['status'] === 'ok';
            // Unsuitable evidence can be explicitly set aside, with the mandatory manual reason.
            // The original payload is retained even when the independently chosen values coincide.
            abort_unless($hasAi || $data['decision'] === 'manual', 422, 'Choose the applicable review decision.');
            $matches = $hasAi && $data['priority'] === $payload['priority'] && (bool) $data['possible_urgent'] === $payload['possible_urgent'];
            abort_if(($data['decision'] === 'accepted' && ! $matches)
                || (in_array($data['decision'], ['modified', 'overridden'], true) && $matches), 422, 'The review decision must match the selected values.');
            $before = $this->lifecycle->snapshot($locked, $case, $appointment);
            $evidence = ['original' => app(HitlReviewService::class)->evidence($assessment), 'reviewed_payload' => $payload];
            // Existing database vocabulary is preserved; the classifier never emits Normal/Urgent.
            $storedPriority = $data['priority'] === 'Moderate' ? 'Normal' : $data['priority'];
            $locked->update(['priority' => $storedPriority]);
            $case->update(['priority' => $storedPriority]);
            $assessment->update(['priority_ai_review' => [
                'decision' => $data['decision'], 'priority' => $data['priority'], 'possible_urgent' => (bool) $data['possible_urgent'],
                'reviewed_by' => $fresh->id, 'reviewed_at' => now('UTC')->toIso8601String(),
                'review_notes' => $data['review_notes'] ?? null, 'revision' => (int) $data['revision'], 'input_sha256' => $data['input_sha256'],
            ]]);
            app(HitlReviewService::class)->append($locked, $fresh, 'priority_review', [
                'evidence' => $evidence, 'decision' => $assessment->priority_ai_review,
                'before' => $before, 'after_priority' => $storedPriority]);
            $this->lifecycle->record($locked, $case, $appointment, $fresh,
                $data['decision'] === 'accepted' ? 'assessment_accepted' : 'assessment_modified',
                'Priority reviewed', $before);
            $locked->setRelation('triageLog', $assessment);
            return $this->current($locked, $fresh);
        });
    }

    public function assertLegacyPriority(ConsultationRequest $request, string $priority): void
    {
        abort_if($request->triageLog?->priority_ai_review && $priority !== $request->priority,
            409, 'The validated priority changed. Refresh the review form.');
    }

    private function activePayload(AiTriageLog $assessment): ?array
    {
        $head = HitlRecord::where('consultation_request_id', $assessment->consultation_request_id)
            ->where('kind', 'priority_evidence')->latest('id')->first();
        if ($head && (int) ($head->payload['revision'] ?? -1) === (int) $assessment->priority_ai_revision) return $head->payload['result'];
        return $assessment->priority_ai_payload;
    }

    private function authorize(ConsultationRequest $request, User $actor, bool $awaitingReview = true): void
    {
        abort_unless($actor->isFaculty() && $actor->account_status === 'active' && ! $actor->trashed()
            && (int) $request->assigned_faculty_id === (int) $actor->id
            && ConsultationCase::where('consultation_request_id', $request->id)
                ->where(fn ($query) => CaseAccess::scopeFullCases($query, $actor))->exists(), 403, 'This request is unavailable.');
        if (! $awaitingReview) return;
        $reason = $this->reviewBlockReason($request);
        abort_if($reason !== null, 409, $reason ?? 'The request is no longer awaiting review.');
    }

    private function reviewBlockReason(ConsultationRequest $request): ?string
    {
        if (! in_array($request->request_status, ['submitted', 'faculty_review'], true)
            || in_array($request->consultationCase?->case_status, CaseLifecycleService::TERMINAL_CASES, true)
            || $request->appointments()->exists()) return 'The request is no longer awaiting review.';
        if (app(ClarificationService::class)->hasPending($request)) return 'Wait for the student response before reviewing.';
        return null;
    }

    private function fingerprint(ConsultationRequest $request): string
    {
        return hash('sha256', json_encode([$request->getAttributes(), $request->consultationCase?->getAttributes(),
            app(ClarificationService::class)->headState($request)], JSON_THROW_ON_ERROR));
    }
}
