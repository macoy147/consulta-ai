@extends('layouts.dashboard')
@section('title','Users and roles - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Users & roles</h1></div></div>

<div class="row g-4">
<div class="col-xl-4">
<form method="POST" action="{{ route('admin.users.store') }}" class="app-card">@csrf
    <div class="section-title"><div><h2>Create account</h2></div></div>
    <div class="mb-3"><label class="form-label">Account role</label><select id="managed-role" name="role" class="form-select" required><option value="student">Student</option><option value="faculty">Faculty</option></select></div>
    <div class="mb-3"><label class="form-label">Full name</label><input name="name" value="{{ old('name') }}" class="form-control" required></div>
    <div class="mb-3"><label class="form-label" id="managed-id-label">Student ID</label><input id="managed-id" name="institutional_id" value="{{ old('institutional_id') }}" class="form-control" required><div class="form-text" id="managed-id-help">8 digits</div></div>
    <div class="mb-3"><label class="form-label">Email address</label><input type="email" name="email" value="{{ old('email') }}" class="form-control" required></div>
    <div id="student-fields"><div class="row g-2 mb-3"><div class="col"><label class="form-label">Course</label><input name="program_code" value="{{ old('program_code','BSIT') }}" class="form-control"></div><div class="col"><label class="form-label">Year level</label><input name="year_level" value="{{ old('year_level','Third Year') }}" class="form-control"></div></div><div class="mb-3"><label class="form-label">Section</label><input name="section_code" value="{{ old('section_code','3B') }}" class="form-control"></div></div>
    <div id="faculty-fields" style="display:none"><div class="mb-3"><label class="form-label">Department</label><input name="department_name" value="{{ old('department_name','Computing Studies') }}" class="form-control"></div><div class="mb-3"><label class="form-label">Position title</label><input name="position_title" value="{{ old('position_title','Faculty Member') }}" class="form-control"></div></div>
    <div class="row g-2 mb-3"><div class="col"><label class="form-label">Password</label><input type="password" name="password" class="form-control" minlength="8" required></div><div class="col"><label class="form-label">Confirm password</label><input type="password" name="password_confirmation" class="form-control" minlength="8" required></div></div>
    <button class="btn btn-charcoal w-100">Create account</button>
</form>
</div>

<div class="col-xl-8"><div class="app-card">
    <div class="section-title"><div><h2>Student and Faculty accounts</h2></div></div>
    <form method="GET" class="row g-2 mb-3"><div class="col-md-5"><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Name, email, or ID"></div><div class="col-md-3"><select name="role" class="form-select"><option value="">All roles</option><option value="student" @selected(request('role')==='student')>Student</option><option value="faculty" @selected(request('role')==='faculty')>Faculty</option></select></div><div class="col-md-2"><select name="status" class="form-select"><option value="">All status</option><option value="active" @selected(request('status')==='active')>Active</option><option value="inactive" @selected(request('status')==='inactive')>Inactive</option></select></div><div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Filter</button></div></form>
    <div class="table-responsive"><table class="table"><thead><tr><th>User</th><th>Institutional ID</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    @forelse($users as $account)<tr><td><strong>{{ $account->name }}</strong><br><small>{{ $account->email }}</small></td><td>{{ $account->institutional_id }}</td><td>{{ $account->roleLabel() }}</td><td><span class="status-badge status-{{ $account->account_status==='active'?'active':'inactive' }}">{{ ucfirst($account->account_status) }}</span></td><td><div class="action-row"><form method="POST" action="{{ route('admin.users.toggle',$account) }}">@csrf<button class="btn btn-sm btn-outline-charcoal">{{ $account->account_status==='active'?'Deactivate':'Activate' }}</button></form><form method="POST" action="{{ route('admin.users.destroy',$account) }}" onsubmit="return confirm('Delete this account? Existing transaction records will be preserved.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form></div></td></tr>
    @empty<tr><td colspan="5"><div class="empty-state"><strong>No matching accounts</strong></div></td></tr>@endforelse
    </tbody></table></div>
</div></div>
</div>
@push('scripts')<script>const role=document.getElementById('managed-role'),student=document.getElementById('student-fields'),faculty=document.getElementById('faculty-fields'),idInput=document.getElementById('managed-id'),idLabel=document.getElementById('managed-id-label'),idHelp=document.getElementById('managed-id-help');function switchFields(){const isStudent=role.value==='student';student.style.display=isStudent?'':'none';faculty.style.display=isStudent?'none':'';idLabel.textContent=isStudent?'Student ID':'Employee / Institutional ID';idHelp.textContent=isStudent?'8 digits':'Institutional staff ID';if(isStudent){idInput.setAttribute('pattern','[0-9]{8}');idInput.setAttribute('maxlength','8');idInput.setAttribute('inputmode','numeric');}else{idInput.removeAttribute('pattern');idInput.setAttribute('maxlength','50');idInput.removeAttribute('inputmode');}}role.addEventListener('change',switchFields);switchFields();</script>@endpush
@endsection
