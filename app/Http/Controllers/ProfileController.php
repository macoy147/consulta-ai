<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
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
        $before = $user->only(['name', 'display_name', 'contact_number', 'position_title', 'office_location', 'notification_email_enabled']);
        $user->update([
            ...$validated,
            'notification_email_enabled' => $request->boolean('notification_email_enabled'),
        ]);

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
        $user->update(['password' => $validated['password']]);

        return back()->with('success', 'Password changed successfully.');
    }
}
