<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\GoogleAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    public function __construct(
        private readonly GoogleAuthService $googleAuth,
        private readonly AuditService $audit,
    ) {}

    public function redirect(): RedirectResponse
    {
        if (! $this->googleAuth->isConfigured()) {
            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in is not currently configured. Use institutional password sign-in.',
            ]);
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! $this->googleAuth->isConfigured()) {
            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in is not currently configured. Use institutional password sign-in.',
            ]);
        }

        if ($request->filled('error')) {
            $this->audit->log('account.google_login_rejected', null, null, [
                'auth_method' => 'google',
                'rejection_reason' => 'cancelled',
            ]);

            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in was cancelled. You can try again or sign in with your institutional password.',
            ]);
        }

        try {
            $socialiteUser = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            $this->audit->log('account.google_login_rejected', null, null, [
                'auth_method' => 'google',
                'rejection_reason' => 'invalid_state',
            ]);

            return redirect()->route('login')->withErrors([
                'google' => 'Your Google sign-in session expired. Please try again.',
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Google OAuth callback failed.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);
            $this->audit->log('account.google_login_rejected', null, null, [
                'auth_method' => 'google',
                'rejection_reason' => 'provider_error',
            ]);

            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in could not be completed. Please try again or use your institutional password.',
            ]);
        }

        $raw = method_exists($socialiteUser, 'getRaw') ? (array) $socialiteUser->getRaw() : [];
        $emailVerified = ($raw['email_verified'] ?? $raw['verified_email'] ?? false) === true;

        $result = $this->googleAuth->resolveCallback([
            'sub' => $socialiteUser->getId(),
            'email' => $socialiteUser->getEmail(),
            'email_verified' => $emailVerified,
            'name' => $socialiteUser->getName(),
            'avatar' => $socialiteUser->getAvatar(),
        ]);

        if ($result['outcome'] === 'error') {
            return redirect()->route('login')->withErrors(['google' => $result['message']]);
        }

        if ($result['outcome'] === 'onboarding') {
            $request->session()->put(GoogleAuthService::PENDING_SESSION_KEY, $result['pending']);

            return redirect()->route('auth.google.onboarding');
        }

        $user = $result['user'];
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', $user->getAuthPassword());

        return redirect()->intended(route('dashboard.redirect'));
    }

    public function showOnboarding(Request $request): View|RedirectResponse
    {
        $pending = $this->googleAuth->validPendingRegistration($request->session()->get(GoogleAuthService::PENDING_SESSION_KEY));
        if (! $pending) {
            $request->session()->forget(GoogleAuthService::PENDING_SESSION_KEY);

            return redirect()->route('login')->withErrors([
                'google' => 'Your Google sign-in session expired. Please continue with Google again.',
            ]);
        }

        return view('auth.google-onboarding', ['pending' => $pending]);
    }

    public function storeOnboarding(Request $request): RedirectResponse
    {
        $pending = $this->googleAuth->validPendingRegistration($request->session()->get(GoogleAuthService::PENDING_SESSION_KEY));
        if (! $pending) {
            $request->session()->forget(GoogleAuthService::PENDING_SESSION_KEY);

            return redirect()->route('login')->withErrors([
                'google' => 'Your Google sign-in session expired. Please continue with Google again.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'school_id_number' => ['required', 'digits:8'],
        ], [
            'school_id_number.digits' => 'The Student ID must contain exactly 8 digits.',
        ]);

        $lock = Cache::lock('google-onboarding:'.sha1($pending['google_sub']), 10);
        if (! $lock->get()) {
            return redirect()->route('auth.google.onboarding')->withErrors([
                'google' => 'Account setup is already in progress. Please wait a moment and try again.',
            ]);
        }

        try {
            $user = $this->googleAuth->completeStudentOnboarding($pending, $validated);
        } catch (ValidationException $exception) {
            if (array_key_exists('google', $exception->errors())) {
                $request->session()->forget(GoogleAuthService::PENDING_SESSION_KEY);

                return redirect()->route('login')->withErrors($exception->errors());
            }

            throw $exception;
        } finally {
            $lock->release();
        }

        $request->session()->forget(GoogleAuthService::PENDING_SESSION_KEY);
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('password_hash_web', $user->getAuthPassword());

        return redirect()->route('student.dashboard');
    }

    public function cancelOnboarding(Request $request): RedirectResponse
    {
        $request->session()->forget(GoogleAuthService::PENDING_SESSION_KEY);

        return redirect()->route('login');
    }
}
