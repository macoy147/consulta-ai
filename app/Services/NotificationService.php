<?php

namespace App\Services;

use App\Models\SystemNotification;
use App\Models\User;

class NotificationService
{
    public function send(
        User|int $recipient,
        string $title,
        string $message,
        string $type = 'info',
        ?string $actionUrl = null,
        string $priority = 'normal',
    ): SystemNotification {
        return SystemNotification::create([
            'user_id' => $recipient instanceof User ? $recipient->id : $recipient,
            'title' => $title,
            'message' => $message,
            'notification_type' => $type,
            'action_url' => $actionUrl,
            'priority' => $priority,
        ]);
    }

    public function sendToRole(
        string $role,
        string $title,
        string $message,
        string $type = 'info',
        ?string $actionUrl = null,
        string $priority = 'normal',
    ): void {
        User::where('role', $role)
            ->where('account_status', 'active')
            ->each(fn (User $user) => $this->send($user, $title, $message, $type, $actionUrl, $priority));
    }
}
