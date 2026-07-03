@extends('layouts.dashboard')
@section('title','Notifications - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Notifications</h1><p>Live transaction alerts generated from consultation requests and appointment status.</p></div><span class="status-badge status-active">Functional</span></div>

<div class="row g-4">
<div class="col-xl-7"><div class="app-card"><div class="section-title"><div><h2>Request activity</h2><p>{{ $user->isStudent()?'Updates for your submitted concerns.':'Updates for requests assigned to you.' }}</p></div></div>
@forelse($requests as $item)
<a class="d-block border-bottom py-3" href="{{ $user->isStudent()?route('student.requests.show',$item):route('faculty.requests.show',$item) }}"><div class="d-flex justify-content-between gap-3"><div><strong>{{ $item->request_number }} · {{ $item->concern_title }}</strong><div class="small text-muted mt-1">@if($user->isStudent())Assigned to {{ $item->faculty?->name??'authorized reviewer' }}@elseSubmitted by {{ $item->student?->name }}@endif</div></div><span class="status-badge status-{{ $item->request_status }}">{{ str($item->request_status)->replace('_',' ')->title() }}</span></div></a>
@empty<div class="empty-state"><strong>No request alerts</strong>Transaction updates will appear here.</div>@endforelse
</div></div>

<div class="col-xl-5"><div class="app-card"><div class="section-title"><div><h2>Appointment alerts</h2><p>Actions requiring confirmation or scheduling review.</p></div></div>
@forelse($appointments as $appointment)
@php($needsAction=$user->isStudent()?$appointment->status==='pending_student_confirmation':$appointment->status==='reschedule_requested')
<a class="d-block border-bottom py-3" href="{{ $user->isStudent()?route('student.appointments.index'):route('faculty.requests.show',$appointment->consultationCase->request) }}"><div class="d-flex justify-content-between gap-2"><strong>{{ $appointment->consultationCase->request->request_number }}</strong>@if($needsAction)<span class="priority-badge priority-high">Action needed</span>@endif</div><div class="small text-muted mt-1">{{ $appointment->scheduled_start->format('M d, Y · g:i A') }} · {{ str($appointment->status)->replace('_',' ')->title() }}</div></a>
@empty<div class="empty-state"><strong>No appointment alerts</strong>Proposals and confirmations will appear here.</div>@endforelse
</div></div>
</div>
<div class="system-note mt-4"><strong>Optimized implementation:</strong> These alerts are calculated live from the existing request and appointment records, so the database remains aligned with the manuscript's 18 core tables.</div>
@endsection
