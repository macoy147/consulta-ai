<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

class AccountPasswordReset extends ResetPassword
{
    protected function resetUrl($notifiable)
    {
        return rtrim(config('app.url'), '/').route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);
    }
}
