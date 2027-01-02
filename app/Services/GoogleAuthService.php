<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GoogleAuthService
{
    public const PENDING_SESSION_KEY = 'google_pending_registration';

    private const PENDING_TTL_MINUTES = 15;

    public function __construct(
        private readonly AuditService $audit,
        private readonly ManagedAccountService $accounts,
        private readonly EmailVerificationCodeService $verificationCodes,
    ) {}

    public function isConfigured(): bool
    {
        $enabled = (bool) config('services.google.enabled', true);
        $clientId = trim((string) config('services.google.client_id', ''));
        $clientSecret = trim((string) config('services.google.client_secret', ''));

        return $enabled && $clientId !== '' && $clientSecret !== '';
    }

    public function isDomainAllowed(string $email): bool
    {
        $allowed = config('services.google.allowed_domains', []);
        if (! is_array($allowed) || $allowed === []) {
            return true;
        }

        $normalized = Str::lower(trim($email));
        $atPos = strrpos($normalized, '@');
        if ($atPos === false) {
            return false;
        }

        $domain = substr($normalized, $atPos + 1);

        return in_array($domain, $allowed, true);
    }

    /**
     * @param  array{sub: ?string, email: ?string, email_verified: bool, name: ?string, avatar: ?string}  $payload
     * @return array{outcome: 'authenticated', user: User}|array{outcome: 'onboarding', pending: array{google_sub: string, email: string, name: string, avatar: ?string, expires_at: int}}|array{outcome: 'error', message: string}
     */
    public function resolveCallback(array $payload): array
    {
        $sub = is_string($payload['sub'] ?? null) ? trim($payload['sub']) : '';
        $email = is_string($payload['email'] ?? null) ? Str::lower(trim($payload['email'])) : '';
        $emailVerified = ($payload['email_verified'] ?? false) === true;
        $name = is_string($payload['name'] ?? null) && trim($payload['name']) !== ''
            ? trim($payload['name'])
            : Str::before($email, '@');
        $avatar = is_string($payload['avatar'] ?? null) && trim($payload['avatar']) !== ''
            ? Str::limit(trim($payload['avatar']), 2048, '')
            : null;

        if ($sub === '' || $email === '' || ! $emailVerified) {
            $this->audit->log('account.google_login_rejected', null, null, [
                'auth_method' => 'google',
                'rejection_reason' => 'unverified_email',
            ]);

            return [
                'outcome' => 'error',
                'message' => 'Google sign-in requires a verified Google email address.',
            ];
        }

        $bySub = User::withTrashed()->where('google_sub', $sub)->first();
        if ($bySub) {
            if ($bySub->trashed() || $bySub->account_status !== 'active') {
                $this->audit->log('account.login_inactive', $bySub, $bySub, ['auth_method' => 'google']);

                return [
                    'outcome' => 'error',
                    'message' => 'This account is inactive.',
                ];
            }

            $user = DB::transaction(function () use ($bySub, $avatar): ?User {
                $locked = User::withTrashed()->whereKey($bySub->id)->lockForUpdate()->first();
                if (! $locked || $locked->trashed() || $locked->account_status !== 'active') {
                    if ($locked) {
                        $this->audit->log('account.login_inactive', $locked, $locked, ['auth_method' => 'google']);
                    }

                    return null;
                }

                $updates = ['last_login_at' => now()];
                if ($avatar !== null) {
                    $updates['google_avatar'] = $avatar;
                }
                if ($locked->email_verified_at === null) {
                    $updates['email_verified_at'] = now();
                }
                $locked->forceFill($updates)->save();
                $this->audit->log('account.login_succeeded', $locked, $locked, ['auth_method' => 'google']);

                return $locked;
            }, 3);

            if (! $user) {
                return [
                    'outcome' => 'error',
                    'message' => 'This account is inactive.',
                ];
            }

            return ['outcome' => 'authenticated', 'user' => $user];
        }

        $byEmail = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($byEmail) {
            if ($byEmail->trashed() || $byEmail->account_status !== 'active') {
                $this->audit->log('account.login_inactive', $byEmail, $byEmail, ['auth_method' => 'google']);

                return [
                    'outcome' => 'error',
                    'message' => 'This account is inactive.',
                ];
            }

            if ($byEmail->hasGoogleLinked() && $byEmail->google_sub !== $sub) {
                $this->audit->log('account.google_conflict', $byEmail, $byEmail, [
                    'auth_method' => 'google',
                    'rejection_reason' => 'google_sub_conflict',
                ]);

                return [
                    'outcome' => 'error',
                    'message' => 'This email is already linked to a different Google account. Contact an administrator.',
                ];
            }

            $isUnverifiedLocal = $byEmail->usesLocalPassword() && $byEmail->email_verified_at === null;
            if ($isUnverifiedLocal && ! $this->isDomainAllowed($email)) {
                $this->audit->log('account.google_domain_rejected', $byEmail, $byEmail, [
                    'auth_method' => 'google',
                    'rejection_reason' => 'domain_not_allowed',
                ]);

                return [
                    'outcome' => 'error',
                    'message' => 'Sign-in is restricted to approved institutional Google accounts.',
                ];
            }

            $user = DB::transaction(function () use ($byEmail, $sub, $avatar): ?User {
                $locked = User::withTrashed()->whereKey($byEmail->id)->lockForUpdate()->first();
                if (! $locked || $locked->trashed() || $locked->account_status !== 'active') {
                    return null;
                }
                if ($locked->hasGoogleLinked() && $locked->google_sub !== $sub) {
                    return null;
                }

                $unverifiedLocal = $locked->usesLocalPassword() && $locked->email_verified_at === null;
                if ($unverifiedLocal) {
                    // Prevent account pre-hijacking: destroy any unverified local password and tokens.
                    $this->accounts->revokeResetTokens([$locked->email]);
                    $this->verificationCodes->revokeLocked($locked);
                    $locked->forceFill([
                        'password' => Hash::make(Str::random(64)),
                        'has_local_password' => false,
                        'auth_provider' => 'google',
                        'remember_token' => Str::random(60),
                        'google_sub' => $sub,
                        'google_avatar' => $avatar,
                        'google_linked_at' => now(),
                        'email_verified_at' => now(),
                        'last_login_at' => now(),
                    ])->save();
                } else {
                    $locked->forceFill([
                        'google_sub' => $sub,
                        'google_avatar' => $avatar,
                        'google_linked_at' => now(),
                        'auth_provider' => $locked->usesLocalPassword() ? 'hybrid' : 'google',
                        'email_verified_at' => $locked->email_verified_at ?? now(),
                        'last_login_at' => now(),
                    ])->save();
                }

                $this->audit->log('account.google_linked', $locked, $locked, ['auth_method' => 'google']);
                $this->audit->log('account.login_succeeded', $locked, $locked, ['auth_method' => 'google']);

                return $locked;
            }, 3);

            if (! $user) {
                return [
                    'outcome' => 'error',
                    'message' => 'This account could not be signed in with Google. Please try again.',
                ];
            }

            return ['outcome' => 'authenticated', 'user' => $user];
        }

        if (! $this->isDomainAllowed($email)) {
            $this->audit->log('account.google_domain_rejected', null, null, [
                'auth_method' => 'google',
                'rejection_reason' => 'domain_not_allowed',
            ]);

            return [
                'outcome' => 'error',
                'message' => 'Sign-in is restricted to approved institutional Google accounts.',
            ];
        }

        return [
            'outcome' => 'onboarding',
            'pending' => [
                'google_sub' => $sub,
                'email' => $email,
                'name' => $name,
                'avatar' => $avatar,
                'expires_at' => now()->addMinutes(self::PENDING_TTL_MINUTES)->timestamp,
            ],
        ];
    }

    /**
     * @param  array{google_sub?: mixed, email?: mixed, name?: mixed, avatar?: mixed, expires_at?: mixed}|null  $pending
     * @return array{google_sub: string, email: string, name: string, avatar: ?string, expires_at: int}|null
     */
    public function validPendingRegistration(?array $pending): ?array
    {
        if (! is_array($pending)) {
            return null;
        }
        $sub = is_string($pending['google_sub'] ?? null) ? trim($pending['google_sub']) : '';
        $email = is_string($pending['email'] ?? null) ? Str::lower(trim($pending['email'])) : '';
        $name = is_string($pending['name'] ?? null) ? trim($pending['name']) : '';
        $expiresAt = is_int($pending['expires_at'] ?? null) ? $pending['expires_at'] : 0;

        if ($sub === '' || $email === '' || $expiresAt < now()->timestamp) {
            return null;
        }

        return [
            'google_sub' => $sub,
            'email' => $email,
            'name' => $name !== '' ? $name : Str::before($email, '@'),
            'avatar' => is_string($pending['avatar'] ?? null) && trim($pending['avatar']) !== '' ? trim($pending['avatar']) : null,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * @param  array{google_sub: string, email: string, name: string, avatar: ?string, expires_at: int}  $pending
     * @param  array{name: string, school_id_number: string}  $validated
     */
    public function completeStudentOnboarding(array $pending, array $validated): User
    {
        if (! $this->isDomainAllowed($pending['email'])) {
            throw ValidationException::withMessages([
                'google' => 'Sign-in is restricted to approved institutional Google accounts.',
            ]);
        }

        try {
            return DB::transaction(function () use ($pending, $validated): User {
                if (User::withTrashed()->where('google_sub', $pending['google_sub'])->exists()
                    || User::withTrashed()->whereRaw('LOWER(email) = ?', [$pending['email']])->exists()) {
                    throw ValidationException::withMessages([
                        'google' => 'This Google account is already registered. Please sign in again.',
                    ]);
                }

                $studentId = trim($validated['school_id_number']);
                $idUsedInUsers = User::withTrashed()->whereRaw('LOWER(institutional_id) = ?', [Str::lower($studentId)])->exists();
                $idUsedInStaff = DB::table('staff_profiles')->whereRaw('LOWER(employee_number) = ?', [Str::lower($studentId)])->exists();
                if ($idUsedInUsers || $idUsedInStaff) {
                    throw ValidationException::withMessages([
                        'school_id_number' => 'This Student ID is already in use.',
                    ]);
                }

                $user = new User;
                $user->forceFill([
                    'name' => trim($validated['name']),
                    'display_name' => trim($validated['name']),
                    'institutional_id' => $studentId,
                    'email' => $pending['email'],
                    'password' => Hash::make(Str::random(64)),
                    'role' => User::ROLE_STUDENT,
                    'account_status' => 'active',
                    'google_sub' => $pending['google_sub'],
                    'google_avatar' => $pending['avatar'],
                    'google_linked_at' => now(),
                    'auth_provider' => 'google',
                    'has_local_password' => false,
                    'email_verified_at' => now(),
                    'last_login_at' => now(),
                ]);
                $user->save();

                $this->audit->log('account.registered_google', $user, $user, [
                    'role' => User::ROLE_STUDENT,
                    'auth_method' => 'google',
                ]);
                $this->audit->log('account.login_succeeded', $user, $user, ['auth_method' => 'google']);

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException|QueryException $exception) {
            if (! ($exception instanceof UniqueConstraintViolationException) && $exception->getCode() !== '23000') {
                throw $exception;
            }
            if (User::withTrashed()->where('google_sub', $pending['google_sub'])->exists()
                || User::withTrashed()->whereRaw('LOWER(email) = ?', [$pending['email']])->exists()) {
                throw ValidationException::withMessages([
                    'google' => 'This Google account is already registered. Please sign in again.',
                ]);
            }

            throw ValidationException::withMessages([
                'school_id_number' => 'This Student ID is already in use.',
            ]);
        }
    }
}
