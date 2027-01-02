@extends('layouts.dashboard')
@section('title','Edit account - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Edit account</h1></div><a class="btn btn-outline-charcoal" href="{{ route('admin.users.index') }}">Back to accounts</a></div>
<form method="POST" action="{{ route('admin.users.update',$account) }}" class="app-card">@csrf @method('PUT')
<input type="hidden" name="account_revision" value="{{ old('account_revision',$revision) }}">
<div class="row g-3">
<div class="col-md-6"><label class="form-label" for="account-role">Role</label><input id="account-role" class="form-control" value="{{ $account->roleLabel() }}" readonly></div>
<div class="col-md-6"><label class="form-label" for="account-status">Status</label><input id="account-status" class="form-control" value="{{ ucfirst($account->account_status) }}" readonly></div>
<div class="col-md-6"><label class="form-label" for="account-email-status">Email verification</label><input id="account-email-status" class="form-control" value="{{ $account->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}" readonly></div>
<div class="col-md-6"><label class="form-label" for="account-auth-method">Sign-in method</label><input id="account-auth-method" class="form-control" value="{{ $account->authMethodLabel() }}" readonly></div>
<div class="col-md-6"><label class="form-label" for="account-name">Full name</label><input id="account-name" name="name" class="form-control" value="{{ old('name',$account->name) }}" maxlength="255" required></div>
<div class="col-md-6"><label class="form-label" for="account-id">{{ $account->isStudent() ? 'Student ID' : 'Employee / institutional ID' }}</label><input id="account-id" name="institutional_id" class="form-control" value="{{ old('institutional_id',$account->institutional_id) }}" maxlength="{{ $account->isStudent() ? 8 : 50 }}" @if($account->isStudent()) pattern="[0-9]{8}" inputmode="numeric" @endif required></div>
<div class="col-md-6"><label class="form-label" for="account-email">Email address</label><input id="account-email" type="email" name="email" class="form-control" value="{{ old('email',$account->email) }}" maxlength="255" required><div class="form-text">Changing email unlinks any connected Google account until the new address signs in.</div></div>
<div class="col-md-6"><label class="form-label" for="account-contact">Contact number</label><input id="account-contact" type="tel" name="contact_number" class="form-control" value="{{ old('contact_number',$account->contact_number) }}" maxlength="30"></div>
@unless($account->isStudent())
<div class="col-md-6"><label class="form-label" for="account-department">Department</label><input id="account-department" class="form-control" value="{{ $account->department_name }}" readonly></div>
<div class="col-md-6"><label class="form-label" for="account-position">Position title</label><input id="account-position" name="position_title" class="form-control" value="{{ old('position_title',$account->position_title) }}" maxlength="255"></div>
<div class="col-md-6"><label class="form-label" for="account-office">Office location</label><input id="account-office" name="office_location" class="form-control" value="{{ old('office_location',$account->office_location) }}" maxlength="255"></div>
@endunless
</div>
<div class="action-row mt-4"><button class="btn btn-charcoal">Save changes</button><a class="btn btn-outline-charcoal" href="{{ route('admin.users.index') }}">Cancel</a></div>
</form>
@endsection
