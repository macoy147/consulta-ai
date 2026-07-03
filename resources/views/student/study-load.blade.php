@extends('layouts.dashboard')
@section('title', 'Verified study load - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Verified study load</h1><p>This authoritative enrollment context is used for deterministic subject-to-faculty routing. It is not an AI decision.</p></div></div>

@if(!$studyLoad)
    <div class="app-card"><div class="empty-state"><strong>No active verified study load</strong>An authorized administrator must import or encode your current enrollment before subject-specific routing can be used.</div></div>
@else
    <div class="app-card mb-4">
        <div class="detail-grid">
            <div class="detail-item"><span>Academic term</span><strong>{{ $studyLoad->term?->name }}</strong></div>
            <div class="detail-item"><span>Enrollment</span><strong>{{ str($studyLoad->enrollment_status)->replace('_', ' ')->title() }}</strong></div>
            <div class="detail-item"><span>Program</span><strong>{{ $studyLoad->program?->code }} · {{ $studyLoad->program?->name }}</strong></div>
            <div class="detail-item"><span>Year / Section</span><strong>{{ $studyLoad->year_level }} · {{ $studyLoad->section?->code ?? 'Non-blocked' }}</strong></div>
            <div class="detail-item"><span>Source</span><strong>{{ str($studyLoad->source)->replace('_', ' ')->title() }}</strong></div>
            <div class="detail-item"><span>Verified</span><strong>{{ $studyLoad->imported_at?->format('M d, Y g:i A') ?? 'Recorded by authorized personnel' }}</strong></div>
        </div>
    </div>
    <div class="app-card">
        <div class="section-title"><div><h2>Enrolled class offerings</h2><p>Routing uses the exact EDP offering and official faculty assignment.</p></div><a class="btn btn-charcoal btn-sm" href="{{ route('student.requests.create') }}">Use in a request</a></div>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>EDP</th><th>Subject</th><th>Type</th><th>Schedule</th><th>Room / Mode</th><th>Assigned faculty</th></tr></thead>
            <tbody>
            @foreach($studyLoad->items as $item)
                @php($offering = $item->classOffering)
                <tr>
                    <td><strong>{{ $offering?->edp_code }}</strong></td>
                    <td>{{ $offering?->subject?->code }}<br><small class="text-muted">{{ $offering?->subject?->title }}</small></td>
                    <td>{{ ucfirst($offering?->class_type) }}</td>
                    <td>@forelse($offering?->schedules ?? [] as $schedule)<div>{{ $schedule->day_of_week }} · {{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</div>@empty<span class="text-muted">Not encoded</span>@endforelse</td>
                    <td>{{ $offering?->schedules->first()?->room_or_location ?? str($offering?->delivery_mode)->replace('_', ' ')->title() }}</td>
                    <td>{{ $offering?->activeFacultyAssignment?->faculty?->name ?? 'Awaiting official assignment' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
@endif
@endsection
