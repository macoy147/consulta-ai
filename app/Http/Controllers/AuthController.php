<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function landing()
    {
        return view('auth.landing');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'school_id_number' => ['nullable', 'string', 'max:50', 'unique:users,school_id_number'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);

        $student = User::create([
            'name' => $validated['name'],
            'display_name' => $validated['name'],
            'school_id_number' => $validated['school_id_number'] ?? null,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'student',
            'account_status' => 'active',
        ]);

        Auth::login($student);

        return redirect()->route('student.dashboard');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'Invalid email or password.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        if (Auth::user()->account_status !== 'active') {
            Auth::logout();

            return back()->withErrors([
                'email' => 'This account is inactive. Please contact the administrator.',
            ]);
        }

        Auth::user()->update(['last_login_at' => now()]);

        return redirect()->route('dashboard.redirect');
    }

    public function redirectAfterLogin()
    {
        return match (Auth::user()->role) {
            'admin' => redirect()->route('admin.dashboard'),
            'faculty' => redirect()->route('faculty.dashboard'),
            default => redirect()->route('student.dashboard'),
        };
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing');
    }
}
