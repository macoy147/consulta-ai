@extends('layouts.dashboard')
@section('title', 'New consultation request - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>New consultation request</h1><p>Describe the support you need. Subject concerns use your verified study load; sensitive concerns use restricted routing.</p></div></div>

<form method="POST" action="{{ route('student.requests.store') }}" enctype="multipart/form-data" class="app-card" id="request-form">
    @csrf
    <div class="form-section">
        <div class="form-section-title">1. Choose the request type</div>
        <div class="row g-3">
            <div class="col-lg-6">
                <label class="form-label" for="request_type">Consultation type</label>
                <select id="request_type" name="request_type" class="form-select" required>
                    <option value="">Select a type</option>
                    <option value="subject" @selected(old('request_type') === 'subject')>Subject-specific consultation</option>
                    <option value="advising" @selected(old('request_type') === 'advising')>Academic advising</option>
                    <option value="policy" @selected(old('request_type') === 'policy')>Policy exception / Dean review</option>
                    <option value="welfare" @selected(old('request_type') === 'welfare')>Student welfare / support</option>
                    <option value="general" @selected(old('request_type') === 'general')>General consultation</option>
                </select>
            </div>
            <div class="col-lg-6" id="study-load-field">
                <label class="form-label" for="study_load_item_id">Verified study-load subject</label>
                <select id="study_load_item_id" name="study_load_item_id" class="form-select">
                    <option value="">Select an enrolled class</option>
                    @foreach($studyLoad?->items ?? [] as $item)
                        @php($offering = $item->classOffering)
                        <option value="{{ $item->id }}" @selected((string) old('study_load_item_id') === (string) $item->id)>{{ $offering?->subject?->code }} · {{ $offering?->subject?->title }} · EDP {{ $offering?->edp_code }} · {{ $offering?->activeFacultyAssignment?->faculty?->name ?? 'No faculty assignment' }}</option>
                    @endforeach
                </select>
                @if(!$studyLoad)<div class="form-text text-danger">No active verified study load is connected to your account.</div>@else<div class="form-text">The assigned faculty is resolved from the exact EDP offering.</div>@endif
            </div>
            <div class="col-lg-6" id="recipient-field">
                <label class="form-label" for="student_selected_recipient_id">Preferred adviser or faculty <span class="text-muted">(optional)</span></label>
                <select id="student_selected_recipient_id" name="student_selected_recipient_id" class="form-select">
                    <option value="">Let the routing rules choose</option>
                    @foreach($facultyMembers as $faculty)<option value="{{ $faculty->id }}" @selected((string) old('student_selected_recipient_id') === (string) $faculty->id)>{{ $faculty->name }} · {{ $faculty->position_title ?: 'Faculty' }}</option>@endforeach
                </select>
                <div class="form-text">A preference is not a final routing decision.</div>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title">2. Explain the concern</div>
        <div class="mb-3"><label class="form-label" for="concern_title">Short title</label><input id="concern_title" name="concern_title" value="{{ old('concern_title') }}" class="form-control" maxlength="160" required></div>
        <div class="mb-3"><label class="form-label" for="concern_description">Concern details</label><textarea id="concern_description" name="concern_description" class="form-control" rows="7" maxlength="5000" required>{{ old('concern_description') }}</textarea><div class="form-text">Include the context needed for an authorized reviewer. Avoid unrelated sensitive details.</div></div>
        <label class="form-label" for="attachments">Supporting documents <span class="text-muted">(optional, up to 3 files)</span></label>
        <input id="attachments" type="file" name="attachments[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
        <div class="form-text">PDF, image, or Word document; maximum 5 MB each. Files are stored privately and checked on download.</div>
    </div>

    <div class="form-section">
        <div class="form-section-title">3. Appointment preferences</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="preferred_date">Preferred date</label><input id="preferred_date" type="date" name="preferred_date" value="{{ old('preferred_date') }}" min="{{ today()->format('Y-m-d') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label" for="preferred_time">Preferred start time</label><input id="preferred_time" type="time" name="preferred_time" value="{{ old('preferred_time') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label" for="preferred_mode">Preferred mode</label><select id="preferred_mode" name="preferred_mode" class="form-select" required><option @selected(old('preferred_mode') === 'Either')>Either</option><option @selected(old('preferred_mode') === 'Face-to-face')>Face-to-face</option><option @selected(old('preferred_mode') === 'Online')>Online</option></select></div>
        </div>
        <div class="system-note mt-3">The scheduler recommends only available slots that do not overlap your verified class schedule, existing appointments, or the faculty member’s teaching schedule.</div>
    </div>

    <div class="form-section">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="privacy_acknowledgment" name="privacy_acknowledgment" required @checked(old('privacy_acknowledgment'))>
            <label class="form-check-label small" for="privacy_acknowledgment">I understand that my request will be processed only for consultation, advising, referral, scheduling, and case-management purposes. Automated category and priority outputs are suggestions reviewed by authorized personnel.</label>
        </div>
    </div>

    <div class="action-row mt-4"><button class="btn btn-charcoal" type="submit">Submit and route request</button><a class="btn btn-outline-charcoal" href="{{ route('student.requests.index') }}">Cancel</a></div>
</form>

@push('scripts')
<script>
    const type = document.getElementById('request_type');
    const studyField = document.getElementById('study-load-field');
    const studySelect = document.getElementById('study_load_item_id');
    const recipientField = document.getElementById('recipient-field');
    function updateRoutingFields() {
        const subject = type.value === 'subject';
        studyField.style.display = subject ? '' : 'none';
        studySelect.required = subject;
        recipientField.style.display = ['advising', 'general'].includes(type.value) ? '' : 'none';
    }
    type.addEventListener('change', updateRoutingFields);
    updateRoutingFields();
</script>
@endpush
@endsection
