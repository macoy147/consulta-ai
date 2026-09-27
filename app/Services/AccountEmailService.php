<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

class AccountEmailService
{
    public function available(): bool
    {
        if (! config('authentication.email_enabled')) return false;
        $mailer = config('mail.mailers.'.config('mail.default'), []);
        $sender = config('mail.from.address');
        if (! is_string($sender) || ! filter_var($sender, FILTER_VALIDATE_EMAIL) || str_ends_with(strtolower($sender), '@example.com')) return false;

        return match ($mailer['transport'] ?? null) {
            'smtp' => ! empty($mailer['host']),
            'sendmail' => ! empty($mailer['path']),
            'ses', 'ses-v2' => ! empty(config('services.ses.key')) && ! empty(config('services.ses.secret')),
            'postmark' => ! empty(config('services.postmark.key')),
            'resend' => ! empty(config('services.resend.key')),
            default => false,
        };
    }

    public function verificationRequired(): bool
    {
        return (bool) config('authentication.require_verified_email');
    }

    public function verificationMethod(): ?string
    {
        $method = config('authentication.email_verification_method', 'link');
        return is_string($method) && in_array($method, ['link', 'code'], true) ? $method : null;
    }

    public function verificationAvailable(): bool
    {
        if (! $this->available()) return false;
        return match ($this->verificationMethod()) {
            'link' => true,
            'code' => app(EmailVerificationCodeService::class)->ready(),
            default => false,
        };
    }

    public function sendVerification(User $user): string
    {
        if (! $this->verificationAvailable()) return 'unavailable';
        if ($this->verificationMethod() === 'code') return app(EmailVerificationCodeService::class)->issue($user);
        if ($user->hasVerifiedEmail()) return 'verified';
        $key = 'email-verification:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 1)) return 'throttled';
        RateLimiter::hit($key, 60);
        try {
            $user->sendEmailVerificationNotification();
            return 'sent';
        } catch (\Throwable) {
            // Transport exceptions may contain credentials or addresses.
            return 'failed';
        }
    }
}
