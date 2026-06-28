@extends('layouts.dashboard')
@section('title', 'Faculty Accounts - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Faculty Accounts</h1>
    <p>Create and manage faculty access.</p>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="prototype-card mb-3 p-3">
    <a href="{{ route('admin.faculty.create') }}" class="btn btn-primary">Create Faculty Account</a>
</div>

<div class="prototype-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Name</th><th>Email</th><th>Position</th><th>Office</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($facultyAccounts as $faculty)
                <tr>
                    <td>{{ $faculty->name }}</td>
                    <td>{{ $faculty->email }}</td>
                    <td>{{ $faculty->position_title }}</td>
                    <td>{{ $faculty->office_location }}</td>
                    <td><span class="status-badge status-approved">{{ $faculty->account_status }}</span></td>
                    <td>
                        <form method="POST" action="{{ route('admin.faculty.toggle', $faculty) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-secondary" type="submit">
                                {{ $faculty->account_status === 'active' ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No faculty accounts.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $facultyAccounts->links() }}</div>
</div>
@endsection
