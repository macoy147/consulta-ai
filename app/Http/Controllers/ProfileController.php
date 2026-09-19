<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile.edit', ['user' => $request->user()]);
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

        $user = $request->user();
        if ($user->isStudent()) {
            unset($validated['position_title'], $validated['office_location']);
        }
        DB::transaction(function () use ($user, $validated, $request) {
            $user->update([
                ...$validated,
                'notification_email_enabled' => $request->boolean('notification_email_enabled'),
            ]);
            if ($user->wasChanged()) {
                app(NotificationService::class)->accountChanged($user, 'profile_updated', $user);
                app(AuditService::class)->log('account.profile_updated', $user, $user, ['changed_fields' => array_keys($user->getChanges())]);
            }
        });

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'The current password is incorrect.',
            'password.confirmed' => 'The new password and confirmation do not match.',
        ]);

        $user = $request->user();
        DB::transaction(function () use ($user, $validated) {
            $user->update(['password' => $validated['password']]);
            app(NotificationService::class)->accountChanged($user, 'password_changed', $user);
            app(AuditService::class)->log('account.password_changed', $user, $user);
        });

        return back()->with('success', 'Password changed successfully.');
    }
}
