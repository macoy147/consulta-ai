<section class="app-card mb-4" aria-labelledby="academic-records-heading">
    <div class="section-title"><h2 id="academic-records-heading">Academic records</h2></div>
    <div class="row g-3">
        <div class="col-sm-6"><div class="detail-item"><span>Email verification</span><strong>{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</strong></div></div>
        <div class="col-sm-6"><div class="detail-item"><span>Current study load</span><strong>{{ $academicStudyLoad ? 'Verified' : 'No verified study load' }}</strong></div></div>
        @if($academicStudyLoad)
            <div class="col-12"><div class="detail-item"><span>Academic term</span><strong>{{ $academicStudyLoad->term->term_name }}</strong></div></div>
            <div class="col-12"><div class="detail-item"><span>Course / program</span><strong>{{ $academicStudyLoad->program_code }} · {{ $academicStudyLoad->program_name }}</strong></div></div>
            <div class="col-sm-6"><div class="detail-item"><span>Year level</span><strong>{{ $academicStudyLoad->year_level }}</strong></div></div>
            <div class="col-sm-6"><div class="detail-item"><span>Section</span><strong>{{ $academicStudyLoad->section_code ?: 'Not assigned' }}</strong></div></div>
        @endif
    </div>
    <div class="action-row mt-3">
        @unless($user->hasVerifiedEmail())
            <a class="btn btn-outline-charcoal" href="{{ route('verification.notice') }}">Verify email</a>
        @endunless
        @if($academicStudyLoad)
            <a class="btn btn-charcoal" href="{{ route('student.study-load') }}">View verified study load</a>
            <a class="btn btn-outline-charcoal" href="{{ route('student.study-load.ocr') }}">Upload study load</a>
        @else
            <a class="btn btn-charcoal" href="{{ route('student.study-load.ocr') }}">Upload study load</a>
        @endif
    </div>
</section>
