@extends('layouts.dashboard')
@section('title','Users and roles - CONSULTA.AI')
@section('content')
@php($roleLabels = ['student'=>'Student', 'faculty'=>'Faculty', 'dean'=>'Dean', 'guidance_sao'=>'Guidance / SAO'])
<div class="page-heading"><div><h1>Users & roles</h1></div><a class="btn btn-outline-charcoal" href="{{ route('admin.intake.index') }}">Intake recipients</a></div>
<div class="row g-4"><div class="col-xl-4">
<form method="POST" action="{{ route('admin.users.store') }}" class="app-card" id="create-account">@csrf
<div class="section-title"><h2>Create account</h2></div>
<div class="mb-3"><label for="managed-role" class="form-label">Account role</label><select id="managed-role" name="role" class="form-select" required>@foreach($roles as $role)<option value="{{ $role }}" @selected(old('role','student')===$role)>{{ $roleLabels[$role] }}</option>@endforeach</select></div>
<div class="mb-3"><label for="managed-name" class="form-label">Full name</label><input id="managed-name" name="name" value="{{ old('name') }}" class="form-control" maxlength="255" required></div>
<div class="mb-3"><label for="managed-id" class="form-label" id="managed-id-label">Student ID</label><input id="managed-id" name="institutional_id" value="{{ old('institutional_id') }}" class="form-control" aria-describedby="managed-id-help" required><div class="form-text" id="managed-id-help">8 digits</div></div>
<div class="mb-3"><label for="managed-email" class="form-label">Email address</label><input id="managed-email" type="email" name="email" value="{{ old('email') }}" class="form-control" maxlength="255" autocomplete="off" required></div>
<div id="student-fields">
<div class="row g-2 mb-3"><div class="col"><label for="managed-course" class="form-label">Course</label><input id="managed-course" name="program_code" value="{{ old('program_code','BSIT') }}" class="form-control" maxlength="30"></div><div class="col"><label for="managed-year" class="form-label">Year level</label><input id="managed-year" name="year_level" value="{{ old('year_level') }}" class="form-control" maxlength="30"></div></div>
<div class="mb-3"><label for="managed-section" class="form-label">Section</label><input id="managed-section" name="section_code" value="{{ old('section_code') }}" class="form-control" maxlength="30"></div>
</div>
<div id="staff-fields" hidden>
<div class="mb-3"><label for="managed-department" class="form-label">Department</label><input id="managed-department" name="department_name" value="{{ old('department_name') }}" class="form-control" maxlength="255"></div>
<div class="mb-3"><label for="managed-position" class="form-label">Position title</label><input id="managed-position" name="position_title" value="{{ old('position_title') }}" class="form-control" maxlength="255"></div>
<div class="mb-3"><label for="managed-office" class="form-label">Office location</label><input id="managed-office" name="office_location" value="{{ old('office_location') }}" class="form-control" maxlength="255"></div>
</div>
<div class="mb-3"><label for="managed-contact" class="form-label">Contact number</label><input id="managed-contact" name="contact_number" value="{{ old('contact_number') }}" class="form-control" maxlength="30" type="tel"></div>
<div class="mb-3">
    <label for="managed-access-mode" class="form-label">Access method</label>
    <select id="managed-access-mode" name="access_mode" class="form-select">
        <option value="google" @selected(old('access_mode', ($googleConfigured ?? false) ? 'google' : 'password') === 'google')>Google Sign-In (no password required)</option>
        <option value="password" @selected(old('access_mode', ($googleConfigured ?? false) ? 'google' : 'password') === 'password')>Institutional password</option>
    </select>
    <div class="form-text" id="managed-access-help">Account links automatically on first Google sign-in using this email.</div>
</div>
<div class="row g-2 mb-3" id="managed-password-fields"><div class="col"><label for="managed-password" class="form-label">Password</label><input id="managed-password" type="password" name="password" class="form-control" autocomplete="new-password" minlength="8" maxlength="72" required></div><div class="col"><label for="managed-confirmation" class="form-label">Confirm password</label><input id="managed-confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" minlength="8" maxlength="72" required></div></div>
<button class="btn btn-charcoal w-100">Create account</button>
</form></div>
<div class="col-xl-8"><div class="app-card">
<div class="section-title"><h2>Accounts</h2></div>
<form method="GET" class="row g-2 mb-3">
<div class="col-md-4"><label for="account-search" class="visually-hidden">Search accounts</label><input id="account-search" name="search" value="{{ request('search') }}" class="form-control" maxlength="100" placeholder="Name, email, or ID"></div>
<div class="col-md-3"><label for="account-role" class="visually-hidden">Filter by role</label><select id="account-role" name="role" class="form-select"><option value="">All roles</option>@foreach($roles as $role)<option value="{{ $role }}" @selected(request('role')===$role)>{{ $roleLabels[$role] }}</option>@endforeach</select></div>
<div class="col-md-3"><label for="account-status" class="visually-hidden">Filter by status</label><select id="account-status" name="status" class="form-select"><option value="">All statuses</option><option value="active" @selected(request('status')==='active')>Active</option><option value="inactive" @selected(request('status')==='inactive')>Inactive</option></select></div>
<div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Filter</button></div>
</form>
<div class="table-responsive"><table class="table table-compact"><thead><tr><th>User</th><th>Institutional ID</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($users as $account)<tr>
<td><strong class="d-block">{{ $account->name }}</strong><small class="text-muted">{{ $account->email }}</small></td><td class="code-mono">{{ $account->institutional_id }}</td><td>{{ $account->roleLabel() }}</td>
<td><span class="status-badge status-{{ $account->account_status==='active'?'active':'inactive' }}">{{ ucfirst($account->account_status) }}</span><br><small class="text-muted">{{ $account->authMethodLabel() }} · {{ $account->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}</small></td>
<td class="col-user-actions"><div class="action-row action-row-compact">
<a class="btn btn-sm btn-outline-charcoal" href="{{ route('admin.users.edit',$account) }}">Edit</a>
<form method="POST" action="{{ route('admin.users.toggle',$account) }}">@csrf<input type="hidden" name="account_revision" value="{{ $accounts->revision($account) }}"><button class="btn btn-sm btn-outline-charcoal">{{ $account->account_status==='active'?'Deactivate':'Activate' }}</button></form>
<form method="POST" action="{{ route('admin.users.destroy',$account) }}" onsubmit="return confirm('Delete this account? Existing records will be preserved.')">@csrf @method('DELETE')<input type="hidden" name="account_revision" value="{{ $accounts->revision($account) }}"><button class="btn btn-sm btn-outline-danger">Delete</button></form>
</div></td></tr>
@empty<tr><td colspan="5"><div class="empty-state"><strong>No matching accounts</strong></div></td></tr>@endforelse
</tbody></table></div>
{{ $users->links() }}
</div></div></div>
@push('scripts')
<script>
(() => {
    const role = document.getElementById('managed-role');
    const student = document.getElementById('student-fields');
    const staff = document.getElementById('staff-fields');
    const id = document.getElementById('managed-id');
    const accessMode = document.getElementById('managed-access-mode');
    const passwordFields = document.getElementById('managed-password-fields');
    const accessHelp = document.getElementById('managed-access-help');
    function syncAccessMode() {
        const isGoogle = accessMode.value === 'google';
        passwordFields.hidden = isGoogle;
        passwordFields.querySelectorAll('input').forEach(input => {
            input.disabled = isGoogle;
            input.required = !isGoogle;
        });
        accessHelp.textContent = isGoogle
            ? 'Account links automatically on first Google sign-in using this email.'
            : 'User signs in with email and password (and can later link Google with the same verified email).';
    }
    function switchFields() {
        const isStudent = role.value === 'student';
        student.hidden = !isStudent;
        staff.hidden = isStudent;
        student.querySelectorAll('input').forEach(input => input.disabled = !isStudent);
        staff.querySelectorAll('input').forEach(input => input.disabled = isStudent);
        document.getElementById('managed-course').required = isStudent;
        document.getElementById('managed-year').required = isStudent;
        document.getElementById('managed-department').required = !isStudent;
        document.getElementById('managed-id-label').textContent = isStudent ? 'Student ID' : 'Employee / institutional ID';
        document.getElementById('managed-id-help').textContent = isStudent ? '8 digits' : 'Institutional staff ID';
        id.maxLength = isStudent ? 8 : 50;
        if (isStudent) { id.pattern = '[0-9]{8}'; id.inputMode = 'numeric'; }
        else { id.removeAttribute('pattern'); id.removeAttribute('inputmode'); }
    }
    role.addEventListener('change', switchFields);
    accessMode.addEventListener('change', syncAccessMode);
    switchFields();
    syncAccessMode();
})();
</script>
@endpush
@endsection
