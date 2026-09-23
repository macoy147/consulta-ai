@extends('layouts.dashboard')
@section('title', 'Intake recipients - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Intake recipients</h1></div></div>
<nav class="action-row mb-4" aria-label="Academic records">
    @foreach(['offerings' => 'Classes & instructors', 'subjects' => 'Subjects', 'terms' => 'Academic terms', 'enrollments' => 'Enrollments'] as $key => $label)
        <a class="btn btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => $key]) }}">{{ $label }}</a>
    @endforeach
    <a class="btn btn-charcoal" href="{{ route('admin.intake.index') }}" aria-current="page">Intake recipients</a>
    <a class="btn btn-outline-charcoal" href="{{ route('admin.advisers.index') }}">Student advisers</a>
</nav>
<div class="row g-4">
@foreach($routes as $intake)
    @php($status = $statuses[$intake->id])
    @php($editing = (string)old('intake_id') === (string)$intake->id)
    <div class="col-xl-4"><form class="app-card h-100" method="POST" action="{{ route('admin.intake.update', $intake) }}">
        @csrf @method('PUT')
        <input type="hidden" name="intake_id" value="{{ $intake->id }}">
        <input type="hidden" name="revision" value="{{ $editing ? old('revision', $intake->revision) : $intake->revision }}">
        <div class="section-title"><h2>{{ $slots[$intake->route_code]['label'] }}</h2></div>
        <p><span class="status-badge {{ $status['available'] ? 'status-active' : 'status-inactive' }}">{{ $status['label'] }}</span></p>
        @if($status['recipient'])<p class="fw-semibold">{{ $status['recipient']->name }}</p>@endif
        <div class="mb-3"><label for="intake-mode-{{ $intake->id }}" class="form-label">Assignment mode</label>
            <select id="intake-mode-{{ $intake->id }}" name="mode" class="form-select" required>
                @foreach(['single_eligible' => 'Only active '.$slots[$intake->route_code]['label'], 'assigned' => 'Designated recipient', 'disabled' => 'Disable intake'] as $value => $label)
                    <option value="{{ $value }}" @selected(($editing ? old('mode', $intake->mode) : $intake->mode) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-3"><label for="intake-recipient-{{ $intake->id }}" class="form-label">Designated recipient</label>
            <select id="intake-recipient-{{ $intake->id }}" name="recipient_user_id" class="form-select">
                <option value="">Select recipient</option>
                @if($intake->mode === 'assigned' && !$candidates[$intake->route_code]->contains('id', $intake->recipient_user_id))
                    <option value="{{ $intake->recipient_user_id }}" selected disabled>{{ $intake->recipient?->name ?? 'Deleted account' }} (Unavailable)</option>
                @endif
                @foreach($candidates[$intake->route_code] as $recipient)
                    <option value="{{ $recipient->id }}" @selected((string)($editing ? old('recipient_user_id', $intake->recipient_user_id) : $intake->recipient_user_id) === (string)$recipient->id)>{{ $recipient->name }} · {{ $recipient->institutional_id }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-charcoal" type="submit">Save assignment</button>
        @if($intake->updated_by)<p class="small text-muted mt-3 mb-0">Updated by {{ $intake->updatedBy?->name ?? 'Unavailable account' }} · {{ \App\Support\SchoolTime::display($intake->updated_at) }}</p>@endif
    </form></div>
@endforeach
</div>
@endsection
