@if($guidanceIntakeReview)
@php
    $reviewOld = old('form_context') === 'guidance-assessment-review';
    $reviewDecision = $reviewOld && is_string(old('decision')) && in_array(old('decision'), ['accepted', 'modified', 'rejected'], true) ? old('decision') : 'accepted';
    $reviewPriority = $reviewOld && is_string(old('priority')) && in_array(old('priority'), ['Low', 'Normal', 'High', 'Urgent'], true) ? old('priority') : $guidanceIntakeReview['assessment']->suggested_priority;
@endphp
<section class="app-card" id="assessment-review">
    <div class="section-title"><h2>Assessment review</h2><span class="status-badge">Pending review</span></div>
    <div class="detail-grid mb-3">
        <div class="detail-item"><span>Intake recipient to confirm</span><strong>{{ $case->assignedUser?->name }}</strong></div>
        <div class="detail-item"><span>Category</span><strong>{{ $guidanceIntakeReview['assessment']->suggestedCategory->category_name }}</strong></div>
        <div class="detail-item"><span>Suggested priority</span><strong>{{ \App\Support\PriorityLabel::display($guidanceIntakeReview['assessment']->suggested_priority) }}</strong></div>
    </div>
    <form method="POST" action="{{ route('guidance.cases.assessment.review', $case) }}">
        @csrf
        <input type="hidden" name="form_context" value="guidance-assessment-review">
        <input type="hidden" name="assessment_revision" value="{{ $guidanceIntakeReview['revision'] }}">
        <label for="assessment-decision" class="form-label">Decision</label>
        <select id="assessment-decision" name="decision" class="form-select mb-3" required><option value="accepted" @selected($reviewDecision === 'accepted')>Accept suggestion</option><option value="modified" @selected($reviewDecision === 'modified')>Modify priority</option><option value="rejected" @selected($reviewDecision === 'rejected')>Reject intake suggestion</option></select>
        <label for="assessment-priority" class="form-label">Priority</label>
        <select id="assessment-priority" name="priority" class="form-select mb-3" required>@foreach(['Low', 'Normal', 'High', 'Urgent'] as $priority)<option value="{{ $priority }}" @selected($priority === $reviewPriority)>{{ \App\Support\PriorityLabel::display($priority) }}</option>@endforeach</select>
        <label for="assessment-reason" class="form-label">Reason for modification or rejection</label>
        <textarea id="assessment-reason" name="review_notes" class="form-control" rows="3" minlength="5" maxlength="500">{{ old('form_context') === 'guidance-assessment-review' && is_string(old('review_notes')) ? old('review_notes') : '' }}</textarea>
        <button class="btn btn-charcoal mt-3">Save review and confirm recipient</button>
    </form>
</section>
@endif
