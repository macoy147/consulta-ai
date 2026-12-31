<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountEmailService;
use App\Services\AuditService;
use App\Services\GoogleAuthService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 60;

    public function landing()
    {
        return view('auth.landing');
    }

    public function showLogin(Request $request)
    {
        $portal = match ($request->route()->getName()) {
            'student.login' => 'student',
            'staff.login' => 'staff',
            default => 'all',
        };
        $googleConfigured = app(GoogleAuthService::class)->isConfigured();

        return view('auth.login', compact('portal', 'googleConfigured'));
    }

    public function showRegister()
    {
        $googleConfigured = app(GoogleAuthService::class)->isConfigured();

        return view('auth.register', compact('googleConfigured'));
    }

    public function register(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'school_id_number' => ['required', 'digits:8', 'unique:users,institutional_id'],
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$value])->exists()) {
                        $fail('The email has already been taken.');
                    }
                },
            ],
            'password' => [
                'bail', 'required', 'string', 'confirmed', 'min:8', 'max:72',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Please choose a different password.');
                    }
                },
            ],
        ], ['school_id_number.digits' => 'The Student ID must contain exactly 8 digits.']);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'display_name' => $data['name'],
                'institutional_id' => $data['school_id_number'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => User::ROLE_STUDENT,
                'account_status' => 'active',
            ]);
            app(AuditService::class)->log('account.registered', $user, $user, ['role' => $user->role]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', $user->getAuthPassword());

        $email = app(AccountEmailService::class);
        if ($email->verificationAvailable()) {
            $result = $email->sendVerification($user);
            $request->session()->flash('status', $result === 'sent'
                ? 'Verification email sent.'
                : 'The verification email could not be sent. Try again from your profile.');
            $request->session()->flash('status_type', $result === 'sent' ? 'success' : 'warning');
        }
        if ($email->verificationRequired()) {
            return redirect()->route('verification.notice');
        }

        return redirect()->route('student.dashboard');
    }

    public function login(Request $request)
    {
        $this->normalizeEmail($request);
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:4096'],
        ]);
        $key = 'login:'.hash('sha256', $credentials['email'].'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            app(AuditService::class)->log('account.login_throttled');

            return back()->withErrors([
                'email' => "Too many sign-in attempts. Try again in {$seconds} seconds.",
            ])->onlyInput('email');
        }

        if (! Auth::attempt([
            'email' => fn (Builder $query) => $query->whereRaw('LOWER(email) = ?', [$credentials['email']]),
            'password' => $credentials['password'],
        ])) {
            RateLimiter::hit($key, self::LOGIN_DECAY_SECONDS);
            app(AuditService::class)->log('account.login_failed');

            return back()->withErrors(['email' => 'Invalid email or password.'])->onlyInput('email');
        }

        if (Auth::user()->account_status !== 'active') {
            RateLimiter::hit($key, self::LOGIN_DECAY_SECONDS);
            try {
                app(AuditService::class)->log('account.login_inactive', Auth::user(), Auth::user());
            } finally {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return back()->withErrors(['email' => 'This account is inactive.'])->onlyInput('email');
        }

        try {
            DB::transaction(function () {
                Auth::user()->update(['last_login_at' => now()]);
                app(AuditService::class)->log('account.login_succeeded', Auth::user(), Auth::user());
            });
        } catch (\Throwable $error) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw $error;
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', Auth::user()->getAuthPassword());

        return redirect()->intended(route('dashboard.redirect'));
    }

    public function redirectAfterLogin()
    {
        return redirect()->route(match (Auth::user()->role) {
            User::ROLE_STUDENT => 'student.dashboard',
            User::ROLE_FACULTY => 'faculty.dashboard',
            User::ROLE_DEAN => 'dean.dashboard',
            User::ROLE_GUIDANCE_SAO => 'guidance.dashboard',
            User::ROLE_ADMIN => 'admin.dashboard',
            default => abort(403),
        });
    }

    public function logout(Request $request)
    {
        try {
            if ($request->user()) {
                app(AuditService::class)->log('account.logged_out', $request->user(), $request->user());
            }
        } finally {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('landing');
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }
}
