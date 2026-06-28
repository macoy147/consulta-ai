<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    private function ensureAdmin(): void
    {
        abort_unless(Auth::user()->role === 'admin', 403, 'Admin access only.');
    }

    public function dashboard()
    {
        $this->ensureAdmin();

        return view('admin.dashboard', [
            'students' => User::where('role', 'student')->count(),
            'faculty' => User::where('role', 'faculty')->count(),
            'activeFaculty' => User::where('role', 'faculty')->where('account_status', 'active')->count(),
            'facultyAccounts' => User::where('role', 'faculty')->latest()->take(8)->get(),
        ]);
    }

    public function facultyIndex()
    {
        $this->ensureAdmin();

        return view('admin.faculty.index', [
            'facultyAccounts' => User::where('role', 'faculty')->latest()->paginate(10),
        ]);
    }

    public function facultyCreate()
    {
        $this->ensureAdmin();

        return view('admin.faculty.create');
    }

    public function facultyStore(Request $request)
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'position_title' => ['nullable', 'string', 'max:255'],
            'office_location' => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        $faculty = User::create([
            'name' => $validated['name'],
            'display_name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'faculty',
            'account_status' => 'active',
            'position_title' => $validated['position_title'] ?? 'Faculty',
            'office_location' => $validated['office_location'] ?? null,
            'created_by' => Auth::id(),
        ]);

        AdminActivityLog::create([
            'admin_id' => Auth::id(),
            'target_user_id' => $faculty->id,
            'action' => 'created_faculty_account',
            'description' => 'Created faculty account for ' . $faculty->email,
        ]);

        return redirect()
            ->route('admin.faculty.index')
            ->with('success', 'Faculty account created.');
    }

    public function facultyToggle(User $user)
    {
        $this->ensureAdmin();

        abort_unless($user->role === 'faculty', 403);

        $user->update([
            'account_status' => $user->account_status === 'active' ? 'inactive' : 'active',
        ]);

        AdminActivityLog::create([
            'admin_id' => Auth::id(),
            'target_user_id' => $user->id,
            'action' => 'updated_faculty_status',
            'description' => 'Changed faculty account status to ' . $user->account_status,
        ]);

        return back()->with('success', 'Faculty account status updated.');
    }
}
