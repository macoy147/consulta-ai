@extends('layouts.public')
@section('title', 'Login - CONSULTA.AI')

@section('content')
<div class="auth-card prototype-card p-4">
    <h3 class="mb-1">Login</h3>
    <p class="text-muted">Use your CONSULTA.AI account.</p>

    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('login.submit') }}">
        @csrf
        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus>
        </div>

        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
        </div>

        <button class="btn btn-primary w-100" type="submit">Login</button>
    </form>

    <hr>

    <div class="small text-muted">
        Demo accounts:<br>
        Admin: admin@consulta.ai / password123<br>
        Faculty: faculty@consulta.ai / password123<br>
        Student: student@consulta.ai / password123
    </div>
</div>
@endsection
