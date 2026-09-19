@extends('layouts.dashboard')
@section('title', 'New consultation request - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>New consultation request</h1></div></div>

<form method="POST" action="{{ route('student.requests.store') }}" enctype="multipart/form-data" class="app-card" id="request-form">
    @csrf
    <div class="form-section">
        <div class="form-section-title">1. Automated request classification</div>
        <div class="row g-3">
            <div class="col-lg-6">
                <label class="form-label" for="study_load_item_id">Verified study-load subject <span class="text-muted">(select when subject-related)</span></label>
                <select id="study_load_item_id" name="study_load_item_id" class="form-select">
                    <option value="">Select an enrolled class</option>
                    @foreach($studyLoad?->items ?? [] as $item)
                        @php($offering = $item->classOffering)
                        <option value="{{ $item->id }}" @selected((string) old('study_load_item_id') === (string) $item->id)>{{ $offering?->subject?->code }} · {{ $offering?->subject?->title }} · EDP {{ $offering?->edp_code }} · {{ $offering?->activeFacultyAssignment?->faculty?->name ?? 'No faculty assignment' }}</option>
                    @endforeach
                </select>
                @if(!$studyLoad)<div class="form-text text-danger">No active verified study load is connected to your account.</div>@else@endif
            </div>
            <div class="col-lg-6">
                <label class="form-label" for="student_selected_recipient_id">Preferred adviser or faculty <span class="text-muted">(optional)</span></label>
                <select id="student_selected_recipient_id" name="student_selected_recipient_id" class="form-select">
                    <option value="">Let the routing rules choose</option>
                    @foreach($facultyMembers as $faculty)<option value="{{ $faculty->id }}" @selected((string) old('student_selected_recipient_id') === (string) $faculty->id)>{{ $faculty->name }} · {{ $faculty->position_title ?: 'Faculty' }}</option>@endforeach
                </select>

            </div>
        </div>

    </div>

    <div class="form-section">
        <div class="form-section-title">2. Explain the concern</div>
        <div class="mb-3"><label class="form-label" for="concern_title">Short title</label><input id="concern_title" name="concern_title" value="{{ old('concern_title') }}" class="form-control" maxlength="160" required></div>
        <div class="mb-3"><label class="form-label" for="concern_description">Concern details</label><textarea id="concern_description" name="concern_description" class="form-control" rows="7" maxlength="5000" required>{{ old('concern_description') }}</textarea></div>
        <label class="form-label" for="attachments">Supporting documents <span class="text-muted">(optional, up to 3 files)</span></label>
        <input id="attachments" type="file" name="attachments[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
        <div class="form-text">PDF, image or Word · 5 MB per file</div>
    </div>

    <div class="form-section">
        <div class="form-section-title">3. Appointment preferences</div>
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="preferred_date">Preferred date</label><input id="preferred_date" type="date" name="preferred_date" value="{{ old('preferred_date') }}" min="{{ today()->format('Y-m-d') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label" for="preferred_time">Preferred start time</label><input id="preferred_time" type="time" name="preferred_time" value="{{ old('preferred_time') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label" for="preferred_mode">Preferred mode</label><select id="preferred_mode" name="preferred_mode" class="form-select" required><option @selected(old('preferred_mode') === 'Either')>Either</option><option @selected(old('preferred_mode') === 'Face-to-face')>Face-to-face</option><option @selected(old('preferred_mode') === 'Online')>Online</option></select></div>
        </div>

    </div>

    <div class="form-section">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" value="1" id="privacy_acknowledgment" name="privacy_acknowledgment" required @checked(old('privacy_acknowledgment'))>
            <label class="form-check-label small" for="privacy_acknowledgment">I consent to processing my request for student support and authorized review.</label>
        </div>
    </div>

    <div class="action-row mt-4"><button class="btn btn-charcoal" type="submit">Submit and route request</button><a class="btn btn-outline-charcoal" href="{{ route('student.requests.index') }}">Cancel</a></div>
</form>

@endsection
