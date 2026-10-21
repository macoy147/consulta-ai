<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\IntakeEligibilityService;
use App\Services\NotificationService;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();
        return view('profile.edit', [
            'user' => $user,
            'academicStudyLoad' => \App\Models\StudyLoad::currentVerifiedForStudent($user),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'position_title' => ['nullable', 'string', 'max:255'],
            'office_location' => ['nullable', 'string', 'max:255'],
            'notification_email_enabled' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($validated, $request) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->first();
            abort_unless($user && $user->account_status === 'active' && in_array($user->role, User::ROLES, true), 403);
            if ($user->isFaculty()) {
                Validator::make($request->all(), ['position_title' => ['prohibited']])->validate();
                unset($validated['position_title']);
            }
            if ($user->isStudent()) unset($validated['position_title'], $validated['office_location']);
            $attributes = [...$validated, 'notification_email_enabled' => $request->boolean('notification_email_enabled')];
            app(IntakeEligibilityService::class)->mutate($user, $attributes, function () use ($user, $attributes) {
                $user->update($attributes);
                return $user;
            });
            if ($user->wasChanged()) {
                app(NotificationService::class)->accountChanged($user, 'profile_updated', $user);
                app(AuditService::class)->log('account.profile_updated', $user, $user, ['changed_fields' => array_keys($user->getChanges())]);
            }
        }, 3);

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['bail', 'required', 'string', 'max:4096', 'current_password:web'],
            'password' => ['bail', 'required', 'string', 'confirmed', 'max:72', Password::min(8)->letters()->numbers(),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) $fail('Please choose a different password.');
                }],
        ], [
            'current_password.current_password' => 'The current password is incorrect.',
            'password.confirmed' => 'The new password and confirmation do not match.',
        ]);

        $user = DB::transaction(function () use ($request, $validated) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->first();
            abort_unless($user && $user->account_status === 'active' && in_array($user->role, User::ROLES, true), 403);
            if (! Hash::check($validated['current_password'], $user->getAuthPassword())) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
            $user->forceFill(['password' => $validated['password'], 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
            if (\Illuminate\Support\Facades\Schema::hasTable(config('auth.passwords.users.table'))) {
                \Illuminate\Support\Facades\Password::broker()->deleteToken($user);
            }
            app(NotificationService::class)->accountChanged($user, 'password_changed', $user);
            app(AuditService::class)->log('account.password_changed', $user, $user);
            return $user;
        });
        // AuthenticateSession must retain the committed password, never a rolled-back model.
        Auth::guard('web')->setUser($user);

        return back()->with('success', 'Password changed successfully.');
    }
}
