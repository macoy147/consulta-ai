@if($clarificationState['can_read'])
@php($clarificationInput = static function ($key, $form, $roundId) {
    if (old('_clarification_form') !== $form || old('_clarification_round_id') !== $roundId) return '';
    $value = old($key); return is_string($value) ? $value : '';
})
<section class="app-card" id="request-clarifications">
    <div class="section-title"><h2>Clarification</h2>@if($clarificationState['pending_id'])<span class="status-badge">Awaiting response</span>@endif</div>
    @forelse($clarifications as $round)
        <article class="form-section mb-3" data-clarification-round="{{ $round['id'] }}">
            <div class="d-flex justify-content-between gap-2 mb-2"><strong>Question {{ $loop->iteration }}</strong><span class="status-badge">{{ str($round['status'])->replace('_', ' ')->title() }}</span></div>
            <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $round['question'] }}</p>
            <p class="small text-muted">{{ \App\Support\SchoolTime::display($round['asked_at']) }}</p>
            @if($round['status'] === 'answered')
                <h3 class="h6">Student response</h3>
                <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $round['response'] }}</p>
                <p class="small text-muted mb-0">{{ \App\Support\SchoolTime::display($round['replied_at']) }}</p>
            @elseif($round['status'] === 'cancelled')
                <h3 class="h6">Cancellation reason</h3>
                <p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $round['cancellation_reason'] }}</p>
                <p class="small text-muted mb-0">{{ \App\Support\SchoolTime::display($round['cancelled_at']) }}</p>
            @elseif($clarificationState['pending_id'] === $round['id'])
                @if($clarificationState['can_reply'])
                    <form id="clarification-reply-form" method="POST" action="{{ route('student.requests.clarifications.reply', [$item, $round['id']]) }}">
                        @csrf <input type="hidden" name="revision" value="{{ $round['revision'] }}">
                        <label for="clarification-response" class="form-label">Your response</label><textarea id="clarification-response" name="text" class="form-control mb-3" rows="4" minlength="5" maxlength="3000" required>{{ $clarificationInput('text', 'reply', $round['id']) }}</textarea>
                        <button class="btn btn-charcoal">Send response</button>
                    </form>
                @elseif($clarificationState['can_cancel'])
                    <details><summary class="btn btn-outline-charcoal">Cancel clarification</summary>
                        <form id="clarification-cancel-form" method="POST" action="{{ route('faculty.requests.clarifications.cancel', [$item, $round['id']]) }}" class="mt-3">
                            @csrf <input type="hidden" name="revision" value="{{ $round['revision'] }}">
                            <label for="clarification-cancel-reason" class="form-label">Cancellation reason</label><textarea id="clarification-cancel-reason" name="reason" class="form-control mb-3" rows="2" minlength="5" maxlength="500" required>{{ $clarificationInput('reason', 'cancel', $round['id']) }}</textarea>
                            <button class="btn btn-outline-danger">Cancel clarification</button>
                        </form>
                    </details>
                @endif
            @endif
        </article>
    @empty<div class="empty-state mb-3">No clarification requested.</div>@endforelse
    @if($clarificationState['can_ask'])
        <form id="clarification-ask-form" method="POST" action="{{ route('faculty.requests.clarifications.ask', $item) }}">
            @csrf
            <input type="hidden" name="expected_clarification_id" value="{{ $clarificationState['latest_id'] }}">
            <input type="hidden" name="revision" value="{{ $clarificationState['revision'] }}">
            <label for="clarification-question" class="form-label">Question for the student</label><textarea id="clarification-question" name="text" class="form-control mb-3" rows="3" minlength="5" maxlength="2000" required>{{ $clarificationInput('text', 'ask', 0) }}</textarea>
            <button class="btn btn-outline-charcoal">Request clarification</button>
        </form>
    @endif
</section>
@endif
