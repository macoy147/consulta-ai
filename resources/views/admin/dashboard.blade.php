@extends('layouts.dashboard')
@section('title', 'Admin Dashboard - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Admin Dashboard</h1>
    <p>Manage faculty accounts for the prototype.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="metric-card"><div class="text-muted">Students</div><div class="metric-number">{{ $students }}</div></div></div>
    <div class="col-md-4"><div class="metric-card"><div class="text-muted">Faculty</div><div class="metric-number">{{ $faculty }}</div></div></div>
    <div class="col-md-4"><div class="metric-card"><div class="text-muted">Active Faculty</div><div class="metric-number">{{ $activeFaculty }}</div></div></div>
</div>

<div class="prototype-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Faculty Accounts</h4>
        <a href="{{ route('admin.faculty.create') }}" class="btn btn-primary btn-sm">Create Faculty</a>
    </div>

    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Name</th><th>Email</th><th>Position</th><th>Status</th></tr></thead>
            <tbody>
            @foreach($facultyAccounts as $faculty)
                <tr>
                    <td>{{ $faculty->name }}</td>
                    <td>{{ $faculty->email }}</td>
                    <td>{{ $faculty->position_title }}</td>
                    <td><span class="status-badge status-approved">{{ $faculty->account_status }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
