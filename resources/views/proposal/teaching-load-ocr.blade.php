@extends('layouts.dashboard')
@section('title', 'Read a teaching load - CONSULTA.AI')
@section('content')
@php($importMode = $importMode ?? false)
<link href="{{ asset('css/study-load-ocr.css') }}" rel="stylesheet">
<div id="study-load-ocr" data-document-type="teaching_load" data-import-mode="{{ $importMode ? 'true' : 'false' }}" data-parse-url="{{ route($importMode ? 'admin.academic.teaching-import.parse' : 'faculty.teaching-load.ocr.parse') }}" data-extract-url="{{ route($importMode ? 'admin.academic.teaching-import.recognize' : 'faculty.teaching-load.ocr.recognize') }}" data-save-url="{{ route($importMode ? 'admin.academic.teaching-import.preview' : 'faculty.teaching-load.ocr.draft') }}" data-pdf-url="{{ asset('vendor/pdfjs') }}" data-engine-url="{{ asset('vendor/tesseract') }}" data-sample-url="{{ asset('samples/teaching-load-sample.png') }}" @if($importMode) data-commit-url="{{ route('admin.academic.teaching-import.commit') }}" data-cancel-url="{{ route('admin.academic.teaching-import.cancel') }}" @endif>
    <div class="page-heading">
        <div><span class="ocr-eyebrow">TEACHING LOAD · OCR</span><h1>{{ $importMode ? 'Import a teaching load' : 'Read a teaching load' }}</h1></div>
        <a class="btn btn-outline-secondary" href="{{ $importMode ? route('admin.academic.index', ['tab' => 'offerings']) : route('faculty.availability.index') }}">{{ $importMode ? 'Classes & instructors' : 'Availability & slots' }}</a>
    </div>
    <ol class="ocr-steps" aria-label="Teaching-load reading steps"><li><span>1</span> Choose a file</li><li><span>2</span> Read and review</li><li><span>3</span> {{ $importMode ? 'Match and verify' : 'Save your draft' }}</li></ol>
    @if($importMode)
    <div class="app-card mb-4"><label class="form-label" for="ocr-import-faculty">Faculty account</label><select class="form-select" id="ocr-import-faculty" required><option value="">Select Faculty</option>@foreach($facultyMembers as $member)<option value="{{ $member->id }}">{{ $member->name }} · {{ $member->institutional_id }}</option>@endforeach</select></div>
    @endif
    <div id="ocr-message" class="alert" role="status" aria-live="polite" hidden></div>
    <noscript><div class="alert alert-warning">Enable JavaScript to read a teaching-load document.</div></noscript>
    <div class="ocr-workspace">
        <section class="app-card ocr-document" aria-labelledby="ocr-document-title">
            <div class="section-title"><h2 id="ocr-document-title">Your document</h2></div>
            <label for="ocr-file" class="ocr-upload"><span class="ocr-upload-icon" aria-hidden="true">↑</span><strong>Choose a teaching-load file</strong><span>PDF, JPG, PNG or WebP · up to 8 MB</span><input id="ocr-file" type="file" accept="application/pdf,.pdf,image/jpeg,image/png,image/webp"></label>
            <div id="ocr-pdf-controls" class="ocr-pdf-controls" hidden><label for="ocr-pdf-page">PDF page</label><select id="ocr-pdf-page" class="form-select" aria-label="PDF page"></select><span id="ocr-pdf-page-count"></span></div>
            <div class="ocr-document-actions"><button id="ocr-sample" class="btn btn-outline-secondary" type="button">Try the sample</button><a href="{{ asset('samples/teaching-load-sample.png') }}" class="ocr-text-link" download>Download sample image</a></div>
            <figure id="ocr-preview-container" class="ocr-preview" hidden><img id="ocr-preview" alt="Selected teaching-load document"><figcaption><span id="ocr-file-name"></span><a id="ocr-open-image" class="ocr-text-link" target="_blank" rel="noopener">Open full-size image</a></figcaption></figure>
            <div class="ocr-field ocr-reader"><label for="ocr-reader">Reader</label><select id="ocr-reader" class="form-control"><option value="tesseract" selected>Standard (Tesseract)</option><option value="trocr" @disabled(!($trocrAvailable ?? false))>{{ ($trocrAvailable ?? false) ? 'TrOCR' : 'TrOCR unavailable' }}</option></select></div>
            <button id="ocr-read" class="btn btn-primary ocr-read-button" type="button" disabled>Read image</button>
            <div id="ocr-progress-area" class="ocr-progress-area" hidden><label id="ocr-progress-label" for="ocr-progress">Preparing reader…</label><progress id="ocr-progress" max="100" value="0"></progress><button id="ocr-cancel" class="ocr-text-link" type="button">Cancel reading</button></div>
        </section>
        <section class="app-card ocr-review" aria-labelledby="ocr-review-title">
            <div class="section-title"><h2 id="ocr-review-title">Review the details</h2><span class="wip-badge">Unverified draft</span></div>
            <div id="ocr-empty" class="ocr-empty"><span aria-hidden="true">Aa</span><h3>No extracted details yet</h3></div>
            <form id="ocr-review-form" hidden>
                <p id="ocr-result-reader" class="ocr-result-reader"></p>
                <div id="ocr-sample-result" class="ocr-inline-note" hidden>Fictional sample</div>
                <div id="ocr-warnings" class="ocr-inline-note" hidden><strong>Check these details</strong><ul id="ocr-warning-list"></ul></div>
                <div class="ocr-field-grid">
                    @foreach(['faculty_name' => 'Faculty name', 'faculty_id' => 'Faculty ID', 'department' => 'Department', 'semester' => 'Semester', 'school_year' => 'School year'] as $key => $label)
                    <div class="ocr-field"><label for="ocr-{{ $key }}">{{ $label }}@if(in_array($key, ['faculty_name','faculty_id'])) <span aria-hidden="true">*</span>@endif</label><input class="form-control" id="ocr-{{ $key }}" name="{{ $key }}" maxlength="{{ \App\Services\TeachingLoadOcrParser::FIELD_LIMITS[$key] }}" @if(in_array($key, ['faculty_name','faculty_id'])) required @endif autocomplete="off"></div>
                    @endforeach
                </div>
                <div class="ocr-subject-heading"><h3>Classes</h3><button id="ocr-add-subject" class="btn btn-outline-secondary btn-sm" type="button">Add class</button></div>
                <div class="table-responsive ocr-subject-table"><table class="table app-table"><thead><tr><th>EDP code *</th><th>Subject code *</th><th>Type</th><th>Units</th><th>Section</th><th>Days</th><th>Time</th><th>Room</th><th><span class="visually-hidden">Remove subject</span></th></tr></thead><tbody id="ocr-subjects"></tbody></table></div>
                <details class="ocr-raw"><summary>Original extracted text</summary><label class="visually-hidden" for="ocr-raw-text">Original extracted text</label><textarea id="ocr-raw-text" class="form-control" rows="9" readonly></textarea></details>
                <div class="ocr-save-panel"><label class="ocr-review-check"><input id="ocr-reviewed" type="checkbox" required><span>{{ $importMode ? 'I checked every extracted row against the supplied document.' : 'I reviewed the details and classes. Save as an unverified draft.' }}</span></label><div class="ocr-save-actions"><button id="ocr-save" class="btn btn-primary" type="submit">{{ $importMode ? 'Review matches' : 'Save reviewed draft' }}</button><button id="ocr-export" class="btn btn-outline-secondary" type="button">Download draft</button></div><p id="ocr-save-status" class="ocr-help" aria-live="polite">{{ $importMode ? 'Matching required before verification.' : 'Review required before saving.' }}</p></div>
            </form>
        </section>
    </div>
    @if($importMode)
    @include('proposal.partials.teaching-load-import-review')
    @endif
</div>
<script type="application/json" id="ocr-initial-draft">@json($draft)</script>
@endsection
@push('scripts')
<script src="{{ asset('vendor/tesseract/tesseract.min.js') }}" defer></script>
<script src="{{ asset('js/ocr-pdf.js') }}" defer></script>
<script src="{{ asset('js/ocr-quality.js') }}" defer></script>
<script src="{{ asset('js/study-load-ocr.js') }}" defer></script>
@if($importMode)<script src="{{ asset('js/teaching-load-import.js') }}" defer></script>@endif
@endpush
