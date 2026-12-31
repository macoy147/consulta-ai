<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountEmailService;
use App\Services\AuditService;
use Closure;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PasswordRecoveryController extends Controller
{
    private const GENERIC_STATUS = 'If an active account matches and delivery is available, a reset link will be sent.';

    private const UNAVAILABLE = 'Password recovery is currently unavailable. Contact administration.';

    private const INVALID_LINK = 'This reset link is invalid or has expired. Request a new link.';

    public function create()
    {
        return response()->view('auth.forgot-password', ['available' => $this->available()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        if (! $this->available()) {
            return back()->withErrors(['email' => self::UNAVAILABLE])->onlyInput('email');
        }

        $key = 'password-recovery:'.hash('sha256', $data['email']);
        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 900);
            try {
                Password::broker()->sendResetLink($this->credentials($data['email']));
            } catch (\Throwable) {
                // Identical response for missing, inactive and delivery-failed accounts.
                // Never log transport exceptions, reset tokens or the requested email.
            }
        }

        return back()->with('status', self::GENERIC_STATUS)->onlyInput('email');
    }

    public function edit(Request $request, string $token)
    {
        abort_if(strlen($token) > 128, 404);
        $email = $request->query('email', '');
        abort_unless(is_string($email) && strlen($email) <= 255, 404);

        return response()->view('auth.reset-password', compact('token', 'email'))
            ->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function update(Request $request)
    {
        $this->normalizeEmail($request);
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:128'],
            'password' => [
                'bail', 'required', 'string', 'confirmed', 'min:8', 'max:72',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('Please choose a different password.');
                    }
                },
            ],
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->onlyInput('email');
        }
        $data = $validator->validated();
        if (! Schema::hasTable(config('auth.passwords.users.table'))) {
            return back()->withErrors(['email' => self::UNAVAILABLE])->onlyInput('email');
        }

        $resetUser = null;
        $status = DB::transaction(function () use ($data, &$resetUser) {
            // Serialize two uses of the same token, including re-checking account state.
            $user = User::whereRaw('LOWER(email) = ?', [$data['email']])->lockForUpdate()->first();
            if (! $user || $user->account_status !== 'active' || ! in_array($user->role, User::ROLES, true) || ! $user->usesLocalPassword()) {
                return Password::INVALID_USER;
            }

            return Password::broker()->reset([
                ...$data, 'email' => $user->email, 'account_status' => 'active', 'role' => User::ROLES,
            ], function (User $user, string $password) use (&$resetUser) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                app(AuditService::class)->log('account.password_reset', $user, $user);
                $resetUser = $user;
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => self::INVALID_LINK])->onlyInput('email');
        }
        event(new PasswordReset($resetUser));
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Password reset. Sign in with your new password.');
    }

    private function credentials(string $email): array
    {
        return [
            'email' => fn (Builder $query) => $query
                ->whereRaw('LOWER(email) = ?', [$email])
                ->where('has_local_password', true),
            'account_status' => 'active',
            'role' => User::ROLES,
        ];
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }

    private function available(): bool
    {
        return app(AccountEmailService::class)->available() && Schema::hasTable(config('auth.passwords.users.table'));
    }
}
