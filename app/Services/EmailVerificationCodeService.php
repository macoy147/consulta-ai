<?php

namespace App\Services;

use App\Models\EmailVerificationChallenge;
use App\Models\User;
use App\Notifications\AccountVerifyEmailCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\{DB, Schema};

class EmailVerificationCodeService
{
    private const TABLE = 'email_verification_challenges';
    private const CODE_PURPOSE = 'consulta.email-verification.code.v1';
    private const ADDRESS_PURPOSE = 'consulta.email-verification.address.v1';
    private const COLUMNS = ['user_id', 'challenge_id', 'code_digest', 'email_digest', 'issued_at',
        'expires_at', 'resend_available_at', 'wrong_attempts', 'issuance_history', 'created_at', 'updated_at'];

    public function ready(): bool
    {
        try {
            return Schema::hasTable(self::TABLE) && Schema::hasColumns(self::TABLE, self::COLUMNS)
                && $this->purposeKey(self::CODE_PURPOSE) !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    public function issue(User $actor): string
    {
        // Nested transactions could retain caller locks across SMTP delivery.
        if (DB::transactionLevel() !== 0 || ! $this->codeMode() || ! $this->ready()
            || ! app(AccountEmailService::class)->available()) return 'unavailable';

        try {
            $reservation = DB::transaction(function () use ($actor): array|string {
            $user = $this->lockUser($actor);
            $now = now('UTC')->getTimestamp();
            if (! $this->eligible($user)) return 'outdated';
            if ($user->hasVerifiedEmail()) return 'verified';
            $challenge = EmailVerificationChallenge::whereKey($user->id)->lockForUpdate()->first();
            if ($challenge && ! $this->validState($challenge, $now)) return 'unavailable';
            $history = $challenge?->issuance_history ?? [];
            $history = array_values(array_filter($history, fn (int $instant) => $instant > $now - 900));
            if (count($history) >= 5 || ($challenge?->resend_available_at !== null && $now < $challenge->resend_available_at)) return 'throttled';
            $code = $this->generateCode();
            $generation = bin2hex(random_bytes(32));
            $email = $this->canonicalEmail($user);
            $digest = $this->codeDigest($user, $email, $generation, $code);
            $address = $this->addressDigest($user, $email);
            if ($digest === null || $address === null) return 'unavailable';
            $history[] = $now;
            if (! $challenge) {
                $challenge = new EmailVerificationChallenge;
                $challenge->user_id = $user->id;
            }
            $challenge->forceFill(['challenge_id' => $generation, 'code_digest' => $digest, 'email_digest' => $address,
                'issued_at' => $now, 'expires_at' => $now + 600, 'resend_available_at' => $now + 60,
                'wrong_attempts' => 0, 'issuance_history' => $history])->save();
            return ['user' => $user, 'challenge_id' => $generation, 'email' => $email, 'code' => $code];
            }, 3);
        } catch (\PDOException) {
            // Reservation SQL can contain keyed verifiers in its bindings.
            return 'unavailable';
        }
        if (is_string($reservation)) return $reservation;

        $sent = false;
        try {
            $this->deliver($reservation['user'], new AccountVerifyEmailCode($reservation['code']));
            $sent = true;
        } catch (\Throwable) {
            // Transport exceptions may contain the code, credentials or recipient.
        } finally {
            unset($reservation['code']);
        }

        try {
            return DB::transaction(function () use ($actor, $reservation, $sent): string {
            $user = $this->lockUser($actor);
            $now = now('UTC')->getTimestamp();
            if (! $user) return 'outdated';
            $challenge = EmailVerificationChallenge::whereKey($user->id)->lockForUpdate()->first();
            if (! $challenge || ! $this->validState($challenge, $now)) return 'outdated';
            if (! hash_equals($reservation['challenge_id'], (string) $challenge->challenge_id)) return 'outdated';
            if (! $sent) {
                $this->clearVerifier($challenge);
                return $this->eligible($user) && ! $user->hasVerifiedEmail()
                    && hash_equals($reservation['email'], $this->canonicalEmail($user)) ? 'failed' : 'outdated';
            }
            if (! $this->eligible($user) || $user->hasVerifiedEmail()
                || ! hash_equals($reservation['email'], $this->canonicalEmail($user))
                || $challenge->code_digest === null || $now >= $challenge->expires_at
                || ! $this->matchesAddress($challenge, $user)) return 'outdated';
            return 'sent';
            }, 3);
        } catch (\PDOException) {
            return 'unavailable';
        }
    }

    public function challengeFor(User $actor): ?array
    {
        if (! $this->codeMode() || ! $this->ready()) return null;
        return DB::transaction(function () use ($actor): ?array {
            $user = User::whereKey($actor->getKey())->sharedLock()->first();
            $now = now('UTC')->getTimestamp();
            if (! $this->eligible($user) || $user->hasVerifiedEmail()) return null;
            $challenge = EmailVerificationChallenge::whereKey($user->id)->sharedLock()->first();
            if (! $challenge || ! $this->validState($challenge, $now) || $challenge->code_digest === null
                || $now >= $challenge->expires_at || ! $this->matchesAddress($challenge, $user)) return null;
            return ['challenge_id' => $challenge->challenge_id, 'expires_at' => $challenge->expires_at,
                'attempts_remaining' => 5 - $challenge->wrong_attempts];
        }, 3);
    }

    public function verify(User $actor, string $challengeId, string $code): string
    {
        if (! $this->codeMode() || ! $this->ready()) return 'unavailable';
        if (! $this->hex($challengeId) || ! preg_match('/\A[0-9]{8}\z/D', $code)) return 'invalid';

        return DB::transaction(function () use ($actor, $challengeId, $code): string {
            $user = $this->lockUser($actor);
            $now = now('UTC')->getTimestamp();
            if (! $this->eligible($user)) return 'outdated';
            if ($user->hasVerifiedEmail()) return 'already_verified';
            $challenge = EmailVerificationChallenge::whereKey($user->id)->lockForUpdate()->first();
            if (! $challenge) return 'outdated';
            if (! $this->validState($challenge, $now)) return 'unavailable';
            if (! hash_equals((string) $challenge->challenge_id, $challengeId)) return 'outdated';
            if ($now >= $challenge->expires_at) return 'expired';
            if ($challenge->wrong_attempts >= 5) return 'exhausted';
            if ($challenge->code_digest === null || ! $this->matchesAddress($challenge, $user)) return 'outdated';
            $expected = $this->codeDigest($user, $this->canonicalEmail($user), $challengeId, $code);
            if ($expected === null) return 'unavailable';
            if (! hash_equals($challenge->code_digest, $expected)) {
                $challenge->wrong_attempts++;
                if ($challenge->wrong_attempts >= 5) {
                    $this->clearVerifier($challenge);
                    return 'exhausted';
                }
                $challenge->save();
                return 'invalid';
            }
            $user->markEmailAsVerified();
            $this->clearVerifier($challenge);
            app(AuditService::class)->log('account.email_verified', $user, $user);
            DB::afterCommit(fn () => event(new Verified($user)));
            return 'verified';
        }, 3);
    }

    public function revokeLocked(User $lockedUser): void
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Email verification revocation requires the caller user lock.');
        if (! Schema::hasTable(self::TABLE)) return;
        $challenge = EmailVerificationChallenge::whereKey($lockedUser->getKey())->lockForUpdate()->first();
        if ($challenge) $this->clearVerifier($challenge);
    }

    protected function generateCode(): string
    {
        return str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    protected function deliver(User $recipient, AccountVerifyEmailCode $notification): void
    {
        $recipient->notify($notification);
    }

    private function codeMode(): bool
    {
        return config('authentication.email_verification_method', 'link') === 'code';
    }

    private function lockUser(User $actor): ?User
    {
        return User::withTrashed()->whereKey($actor->getKey())->lockForUpdate()->first();
    }

    private function eligible(?User $user): bool
    {
        return $user && ! $user->trashed() && $user->account_status === 'active' && in_array($user->role, User::ROLES, true);
    }

    private function canonicalEmail(User $user): string
    {
        return mb_strtolower(trim((string) $user->getEmailForVerification()));
    }

    private function purposeKey(string $purpose): ?string
    {
        try {
            $key = app('encrypter')->getKey();
            if (! is_string($key) || ! Encrypter::supported($key, config('app.cipher', 'AES-256-CBC'))) return null;
            return hash_hmac('sha256', $purpose, $key, true);
        } catch (\Throwable) {
            return null;
        }
    }

    private function codeDigest(User $user, string $email, string $generation, string $code): ?string
    {
        $key = $this->purposeKey(self::CODE_PURPOSE);
        return $key === null ? null : hash_hmac('sha256', json_encode([self::CODE_PURPOSE, (string) $user->getKey(),
            $email, $generation, $code], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $key);
    }

    private function addressDigest(User $user, string $email): ?string
    {
        $key = $this->purposeKey(self::ADDRESS_PURPOSE);
        return $key === null ? null : hash_hmac('sha256', json_encode([self::ADDRESS_PURPOSE, (string) $user->getKey(),
            $email], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $key);
    }

    private function matchesAddress(EmailVerificationChallenge $challenge, User $user): bool
    {
        $expected = $this->addressDigest($user, $this->canonicalEmail($user));
        return $expected !== null && $challenge->email_digest !== null && hash_equals($challenge->email_digest, $expected);
    }

    private function clearVerifier(EmailVerificationChallenge $challenge): void
    {
        if ($challenge->code_digest !== null || $challenge->email_digest !== null || $challenge->isDirty('wrong_attempts')) {
            $challenge->forceFill(['code_digest' => null, 'email_digest' => null])->save();
        }
    }

    private function hex(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/D', $value) === 1;
    }

    private function validState(EmailVerificationChallenge $challenge, int $now): bool
    {
        // Validate raw storage before integer/JSON casts can hide malformed values.
        $raw = $challenge->getRawOriginal();
        foreach (['wrong_attempts', 'issued_at', 'expires_at', 'resend_available_at'] as $field) {
            $value = $raw[$field] ?? null;
            if ($value !== null && ! (is_int($value) || (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]*)\z/D', $value)))) return false;
            if ($value !== null && (strlen((string) $value) > 12 || (int) $value < 0)) return false;
        }
        if (! array_key_exists('wrong_attempts', $raw) || $raw['wrong_attempts'] === null
            || $challenge->wrong_attempts < 0 || $challenge->wrong_attempts > 5) return false;
        try {
            $history = json_decode((string) ($raw['issuance_history'] ?? ''), true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return false;
        }
        if (! is_array($history) || ! array_is_list($history) || count($history) > 5
            || ! str_starts_with(ltrim((string) $raw['issuance_history']), '[')) return false;
        $previous = null;
        foreach ($history as $instant) {
            if (! is_int($instant) || $instant < 0 || $instant > $now || ($previous !== null && $instant <= $previous)) return false;
            $previous = $instant;
        }
        foreach (['challenge_id', 'code_digest', 'email_digest'] as $field) {
            if ($challenge->$field !== null && ! $this->hex($challenge->$field)) return false;
        }
        if (($challenge->code_digest === null) !== ($challenge->email_digest === null)) return false;
        if ($challenge->challenge_id === null) {
            return $challenge->code_digest === null && $challenge->issued_at === null && $challenge->expires_at === null
                && $challenge->resend_available_at === null && $challenge->wrong_attempts === 0 && $history === [];
        }
        return $challenge->issued_at !== null && $challenge->issued_at <= $now
            && $challenge->expires_at === $challenge->issued_at + 600
            && $challenge->resend_available_at === $challenge->issued_at + 60
            && $history !== [] && $history[array_key_last($history)] === $challenge->issued_at
            && ($challenge->code_digest === null || $challenge->wrong_attempts < 5);
    }
}
