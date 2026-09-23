<?php

namespace App\Services;

use App\Models\{CaseActionPlan, CaseEvent, ConcernCategory, ConsultationCase, ConsultationRequest, RequestClarification, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class ClarificationService
{
    public function __construct(private readonly CaseLifecycleService $lifecycle, private readonly AuditService $audit,
        private readonly ClarificationNotificationService $notifications) {}

    public function ask(ConsultationRequest $request, User $actor, array $input): RequestClarification
    {
        $data = $this->validated($input, ['text' => ['required', 'string', 'min:5', 'max:2000'],
            'expected_clarification_id' => ['required', 'integer', 'min:0'], 'revision' => ['required', 'integer', 'min:0', 'max:4294967294']]);
        return $this->withRequest($request, $actor, function ($request, $case, $actor, $participants) use ($data) {
            abort_unless($actor->isFaculty() && $actor->id === (int) $case->assigned_user_id, 403);
            $student = $participants->get($request->student_id);
            if (! $student || $student->trashed() || ! $student->isStudent() || $student->account_status !== 'active')
                throw ValidationException::withMessages(['clarification' => 'The student account is unavailable.']);
            $this->assertPreReview($request, $case);
            $this->assertHead($request, (int) $data['expected_clarification_id'], (int) $data['revision']);
            $round = RequestClarification::create(['consultation_request_id' => $request->id, 'asked_by' => $actor->id,
                'question' => $data['text'], 'status' => 'awaiting_response', 'revision' => 1, 'asked_at' => now()]);
            $this->record($request, $case, $round, $actor, $student, 'requested');
            return $round->fresh();
        });
    }

    public function reply(ConsultationRequest $request, RequestClarification $round, User $actor, array $input): RequestClarification
    {
        $data = $this->validated($input, ['text' => ['required', 'string', 'min:5', 'max:3000'],
            'revision' => ['required', 'integer', 'min:1', 'max:4294967294']]);
        return $this->withRequest($request, $actor, function ($request, $case, $actor, $participants) use ($round, $data) {
            abort_unless($actor->isStudent() && $actor->id === (int) $request->student_id, 403);
            $faculty = $participants->get($case->assigned_user_id);
            if (! $faculty || $faculty->trashed() || ! $faculty->isFaculty() || $faculty->account_status !== 'active')
                throw ValidationException::withMessages(['clarification' => 'The assigned Faculty account is unavailable.']);
            $this->assertPreReview($request, $case);
            $current = $this->pendingRound($request, $round, (int) $data['revision']);
            $current->fill(['status' => 'answered', 'response' => $data['text'], 'replied_by' => $actor->id,
                'replied_at' => now(), 'revision' => $current->revision + 1])->save();
            $this->record($request, $case, $current, $actor, $faculty, 'responded');
            return $current->fresh();
        });
    }

    public function cancel(ConsultationRequest $request, RequestClarification $round, User $actor, array $input): RequestClarification
    {
        $data = $this->validated($input, ['reason' => ['required', 'string', 'min:5', 'max:500'],
            'revision' => ['required', 'integer', 'min:1', 'max:4294967294']]);
        return $this->withRequest($request, $actor, function ($request, $case, $actor, $participants) use ($round, $data) {
            abort_unless($actor->isFaculty() && $actor->id === (int) $case->assigned_user_id, 403);
            // A reasoned cancellation can clear the pending gate after other case work appeared.
            // Parent state is never rolled back or otherwise rewritten by this action.
            $this->lifecycle->assertOpen($case);
            $current = $this->pendingRound($request, $round, (int) $data['revision']);
            $current->fill(['status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now(),
                'cancellation_reason' => $data['reason'], 'revision' => $current->revision + 1])->save();
            $this->record($request, $case, $current, $actor, $participants->get($request->student_id), 'cancelled');
            return $current->fresh();
        });
    }

    public function canRead(ConsultationRequest $request, User $actor): bool
    {
        $current = User::whereKey($actor->id)->where('account_status', 'active')->first();
        return $current && in_array($current->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true)
            && $this->visibleRequests($request, $current)->exists();
    }

    public function canAsk(ConsultationRequest $request, User $actor): bool
    {
        return $this->presentation($request, $actor)['can_ask'];
    }

    /** UI hints only; mutation methods recheck all authority and state under locks. No private text is selected here. */
    public function presentation(ConsultationRequest $request, User $actor): array
    {
        $empty = ['can_read' => false, 'can_ask' => false, 'can_reply' => false, 'can_cancel' => false,
            'pending_id' => null, 'latest_id' => 0, 'revision' => 0, 'status' => null];
        $current = User::whereKey($actor->id)->where('account_status', 'active')->first();
        if (! $current || ! in_array($current->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true)) return $empty;
        $record = $this->visibleRequests($request, $current)->with(['consultationCase', 'faculty', 'student', 'concernCategory'])->first();
        if (! $record) return $empty;
        $head = RequestClarification::whereIn('consultation_request_id', $this->visibleRequests($request, $current)->select('id'))
            ->select(['id', 'revision', 'status'])->latest('id')->first();
        $case = $record->consultationCase;
        $preReview = $record->request_status === 'submitted' && $record->reviewed_at === null && $case->case_status === 'open'
            && ! in_array($record->concernCategory?->category_code, ['student_welfare', 'policy_exception'], true)
            && ! $case->appointments()->exists()
            && ! $case->referrals()->whereIn('status', ['pending', 'accepted', 'in_progress'])->exists()
            && ! CaseActionPlan::where('consultation_case_id', $case->id)->whereIn('status', ['draft', 'published'])->exists()
            && ! \App\Models\OfficeCaseRecord::where('consultation_case_id', $case->id)->whereIn('status', ['draft', 'published'])->exists();
        $pending = $head?->status === 'awaiting_response';
        return ['can_read' => true,
            'can_ask' => $current->isFaculty() && $preReview && ! $pending && $record->student?->isStudent() && $record->student->account_status === 'active',
            'can_reply' => $current->isStudent() && $preReview && $pending && $record->faculty?->isFaculty() && $record->faculty->account_status === 'active',
            'can_cancel' => $current->isFaculty() && $pending && ! in_array($case->case_status, CaseLifecycleService::TERMINAL_CASES, true),
            'pending_id' => $pending ? $head->id : null, 'latest_id' => $head?->id ?? 0, 'revision' => $head?->revision ?? 0, 'status' => $head?->status];
    }

    /** Plaintext is returned only by this participant-scoped DTO; generic model serialization hides private text. */
    public function forRequest(ConsultationRequest $request, User $actor): Collection
    {
        $current = User::whereKey($actor->id)->where('account_status', 'active')->first();
        abort_unless($current && in_array($current->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true), 403);
        $parent = $this->visibleRequests($request, $current);
        abort_unless($parent->exists(), 403);
        // Repeat the parent scope in the data query so a concurrent ownership change cannot leak body text.
        return RequestClarification::whereIn('consultation_request_id', $this->visibleRequests($request, $current)->select('id'))
            ->orderBy('id')->get()->map(fn ($round) => [
                'id' => $round->id, 'revision' => $round->revision, 'status' => $round->status,
                'asked_by' => $round->asked_by, 'question' => $round->question, 'asked_at' => $round->asked_at,
                'response' => $round->response, 'replied_at' => $round->replied_at,
                'cancellation_reason' => $round->cancellation_reason, 'cancelled_at' => $round->cancelled_at,
            ]);
    }

    public function hasPending(ConsultationRequest $request, bool $lock = false): bool
    {
        if ($lock && DB::transactionLevel() < 1) throw new \LogicException('A locked clarification read requires a transaction.');
        return RequestClarification::where('consultation_request_id', $request->id)->where('status', 'awaiting_response')
            ->when($lock, fn ($query) => $query->sharedLock())->exists();
    }

    public function assertNoPending(ConsultationRequest $request, bool $lock = true): void
    {
        if ($this->hasPending($request, $lock)) throw ValidationException::withMessages([
            'clarification' => 'Wait for the student response or cancel the pending clarification first.',
        ]);
    }

    /** A body-free version token for review forms and before/after AI-preview fingerprints. */
    public function headState(ConsultationRequest $request, bool $lock = false): array
    {
        if ($lock && DB::transactionLevel() < 1) throw new \LogicException('A locked clarification read requires a transaction.');
        $head = RequestClarification::where('consultation_request_id', $request->id)->select(['id', 'revision'])
            ->latest('id')->when($lock, fn ($query) => $query->sharedLock())->first();
        return ['id' => $head?->id ?? 0, 'revision' => $head?->revision ?? 0];
    }

    /** Caller holds the parent request/case locks before reviewing or closing this request. */
    public function assertHead(ConsultationRequest $request, int $expectedId, int $revision, bool $lock = true): void
    {
        if ($this->headState($request, $lock) !== ['id' => $expectedId, 'revision' => $revision]) $this->stale();
        $this->assertNoPending($request, $lock);
    }

    private function visibleRequests(ConsultationRequest $request, User $actor): Builder
    {
        return ConsultationRequest::whereKey($request->id)->whereNotIn('request_type', ['welfare', 'policy'])
            // A reviewed policy category does not transfer an academic case to an office.
            // Keep its existing exchange readable to the same actual participants.
            ->whereHas('concernCategory', fn ($q) => $q->where('category_code', '!=', 'student_welfare'))
            ->whereHas('consultationCase', fn ($q) => $q->where('assigned_role', User::ROLE_FACULTY)
                ->whereColumn('consultation_cases.student_id', 'consultation_requests.student_id')
                ->whereColumn('consultation_cases.assigned_user_id', 'consultation_requests.assigned_faculty_id'))
            ->where($actor->isStudent() ? 'student_id' : 'assigned_faculty_id', $actor->id)
            ->whereHas($actor->isStudent() ? 'student' : 'faculty', fn ($q) => $q->where('account_status', 'active')->where('role', $actor->role));
    }

    private function withRequest(ConsultationRequest $bound, User $actor, callable $action): RequestClarification
    {
        $observed = ConsultationRequest::findOrFail($bound->id);
        $case = ConsultationCase::where('consultation_request_id', $observed->id)->firstOrFail();
        return $this->lifecycle->withLockedCase($case, function ($request, $case, $appointment, Collection $participants) use ($observed, $actor, $action) {
            $actor = $participants->get($actor->id);
            abort_unless($actor && ! $actor->trashed() && $actor->account_status === 'active'
                && in_array($actor->role, [User::ROLE_STUDENT, User::ROLE_FACULTY], true), 403);
            abort_unless($request->student_id === $observed->student_id && $request->assigned_faculty_id === $observed->assigned_faculty_id
                && (int) $case->student_id === (int) $request->student_id && (int) $case->assigned_user_id === (int) $request->assigned_faculty_id
                && $case->assigned_role === User::ROLE_FACULTY && $participants->has($request->student_id)
                && $participants->has($case->assigned_user_id), 403);
            $owner = $participants->get($case->assigned_user_id);
            abort_unless($owner && $owner->isFaculty() && ! $owner->trashed(), 403);
            $category = ConcernCategory::whereKey($request->concern_category_id)->sharedLock()->first();
            abort_unless($category && ! in_array($category->category_code, ['student_welfare', 'policy_exception'], true)
                && ! in_array($request->request_type, ['welfare', 'policy'], true), 403);
            return $action($request, $case, $actor, $participants);
        });
    }

    private function assertPreReview(ConsultationRequest $request, ConsultationCase $case): void
    {
        if ($request->request_status !== 'submitted' || $request->reviewed_at !== null || $case->case_status !== 'open'
            || $case->appointments->isNotEmpty()) throw ValidationException::withMessages([
                'clarification' => 'Clarification is available before review and scheduling.',
            ]);
        if ($case->referrals()->whereIn('status', ['pending', 'accepted', 'in_progress'])->sharedLock()->exists()
            || CaseActionPlan::where('consultation_case_id', $case->id)->whereIn('status', ['draft', 'published'])->sharedLock()->exists()
            || app(OfficeRecordService::class)->hasOutstandingForCase($case)) throw ValidationException::withMessages([
                'clarification' => 'Review the outstanding case work before requesting clarification.',
            ]);
    }

    private function pendingRound(ConsultationRequest $request, RequestClarification $bound, int $revision): RequestClarification
    {
        $current = RequestClarification::whereKey($bound->id)->lockForUpdate()->firstOrFail();
        abort_unless($current->consultation_request_id === $request->id, 403);
        $head = RequestClarification::where('consultation_request_id', $request->id)->latest('id')->sharedLock()->first();
        if ($head?->id !== $current->id || $current->revision !== $revision || $current->status !== 'awaiting_response') $this->stale();
        return $current;
    }

    private function validated(array $input, array $rules): array
    {
        foreach (['text', 'reason'] as $key) if (is_string($input[$key] ?? null)) $input[$key] = trim($input[$key]);
        $unknown = array_diff(array_keys($input), array_keys($rules));
        if ($unknown) throw ValidationException::withMessages(['clarification' => 'Submit only the displayed clarification fields.']);
        return Validator::make($input, $rules)->validate();
    }

    private function record(ConsultationRequest $request, ConsultationCase $case, RequestClarification $round, User $actor, ?User $recipient, string $event): void
    {
        $labels = ['requested' => 'Clarification requested', 'responded' => 'Clarification received', 'cancelled' => 'Clarification cancelled'];
        $caseEvent = CaseEvent::create(['consultation_case_id' => $case->id, 'actor_user_id' => $actor->id,
            'event_type' => 'clarification_'.$event, 'label' => $labels[$event], 'visibility_scope' => 'student_visible',
            'metadata' => ['clarification_id' => $round->id, 'record_revision' => $round->revision], 'occurred_at' => now()]);
        $this->audit->log('request.clarification_'.$event, $actor, $request,
            ['clarification_id' => $round->id, 'record_revision' => $round->revision, 'status' => $round->status]);
        if ($recipient) $this->notifications->changed($round, $case, $recipient, $event, $caseEvent);
    }

    private function stale(): never { throw ValidationException::withMessages(['revision' => 'This clarification changed. Refresh the page and review it.']); }
}
