<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountVerifyEmailCode extends Notification
{
    public function __construct(private readonly string $code)
    {
        if (! preg_match('/\A[0-9]{8}\z/D', $code)) throw new \InvalidArgumentException('Invalid verification code format.');
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your email')
            ->line('Your verification code is:')
            ->line($this->code)
            ->line('This code expires in 10 minutes.')
            ->action('Verify email', rtrim(config('app.url'), '/').route('verification.notice', absolute: false));
    }

    public function __debugInfo(): array
    {
        return ['code' => '[redacted]'];
    }
}
