@php
    $officeFieldValue = static function (string $field) use ($officeValues, $officeRecoverInput): string {
        $value = $officeRecoverInput ? old($field) : ($officeValues[$field] ?? '');
        return is_string($value) ? $value : '';
    };
    $officeIsGuidance = $officeRecordType === 'guidance_intervention';
    $officeOutcomes = $officeIsGuidance
        ? ['support_provided' => 'Support provided', 'follow_up_planned' => 'Follow-up planned']
        : ['approved' => 'Approved', 'declined' => 'Declined', 'clarification_requested' => 'Clarification requested'];
@endphp
<input type="hidden" name="record_type" value="{{ $officeRecordType }}">
<div class="row g-3" data-office-record-fields data-office-record-type="{{ $officeRecordType }}">
    <div class="col-12">
        <label for="{{ $officeFieldId }}-title" class="form-label">Private record title</label>
        <input id="{{ $officeFieldId }}-title" name="title" class="form-control" value="{{ $officeFieldValue('title') }}" minlength="3" maxlength="180" required>
    </div>
    <div class="col-md-6">
        <label for="{{ $officeFieldId }}-outcome" class="form-label">{{ $officeIsGuidance ? 'Intervention outcome' : 'Decision' }}</label>
        <select id="{{ $officeFieldId }}-outcome" name="outcome" class="form-select" data-office-outcome required>
            <option value="">Select {{ $officeIsGuidance ? 'outcome' : 'decision' }}</option>
            @foreach($officeOutcomes as $officeOutcome => $officeOutcomeLabel)
                <option value="{{ $officeOutcome }}" @selected($officeFieldValue('outcome') === $officeOutcome)>{{ $officeOutcomeLabel }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label for="{{ $officeFieldId }}-recorded" class="form-label">Record date (PHT)</label>
        <input id="{{ $officeFieldId }}-recorded" name="recorded_on" type="date" class="form-control" max="{{ $officeToday }}" value="{{ $officeFieldValue('recorded_on') }}" required>
    </div>
    @if($officeIsGuidance)
        <div class="col-md-6" data-office-follow-up>
            <label for="{{ $officeFieldId }}-follow-up" class="form-label">Follow-up date (if planned, PHT)</label>
            <input id="{{ $officeFieldId }}-follow-up" name="follow_up_on" type="date" class="form-control" min="{{ $officeToday }}" value="{{ $officeFieldValue('follow_up_on') }}" @required($officeFieldValue('outcome') === 'follow_up_planned')>
        </div>
    @endif
    <div class="col-12">
        <label for="{{ $officeFieldId }}-details" class="form-label">{{ $officeIsGuidance ? 'Private intervention notes' : 'Private decision reason' }}</label>
        <textarea id="{{ $officeFieldId }}-details" name="private_details" class="form-control" rows="4" minlength="5" maxlength="5000" required>{{ $officeFieldValue('private_details') }}</textarea>
    </div>
    <div class="col-12">
        <label for="{{ $officeFieldId }}-student" class="form-label">Message to student (optional)</label>
        <textarea id="{{ $officeFieldId }}-student" name="student_summary" class="form-control" rows="3" minlength="5" maxlength="2000">{{ $officeFieldValue('student_summary') }}</textarea>
    </div>
    <div class="col-12">
        <label for="{{ $officeFieldId }}-staff" class="form-label">Message to case staff (optional)</label>
        <textarea id="{{ $officeFieldId }}-staff" name="staff_summary" class="form-control" rows="3" minlength="5" maxlength="2000">{{ $officeFieldValue('staff_summary') }}</textarea>
    </div>
</div>
